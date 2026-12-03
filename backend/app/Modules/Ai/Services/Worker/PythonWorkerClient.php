<?php

namespace App\Modules\Ai\Services\Worker;

use App\Modules\Ai\DTOs\AiProviderConfig;
use App\Modules\Ai\DTOs\Worker\ImageEmbeddingData;
use App\Modules\Ai\DTOs\Worker\PriceSearchResultData;
use App\Modules\Ai\DTOs\Worker\WorkerHealthData;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Exceptions\AiRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * The ONE way Laravel talks to the Python AI worker (python/, decision #215): HTTP to
 * 127.0.0.1, shared secret in `X-Worker-Secret`, typed DTOs back, failures as
 * AiRequestException like every AI provider. Connection from Admin › Integrations › AI ›
 * Python AI worker (config('ai.providers.local.*'), decision #69). Short calls (health,
 * one image embedding) use `timeout`; the price search uses `long_timeout` and is only
 * called from the queued job on `redis-long`. The worker holds no AI provider key.
 */
class PythonWorkerClient
{
    public const HEALTH_CACHE_SECONDS = 60;

    private const RETRY_BACKOFF_MS = [400, 1200];

    public function baseUrl(): string
    {
        return rtrim((string) (config('ai.providers.local.base_url') ?: 'http://127.0.0.1:8017'), '/');
    }

    public function secret(): ?string
    {
        $secret = config('ai.providers.local.api_key');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== '' && $this->secret() !== null;
    }

    /**
     * Capabilities of the worker, cached for a minute (availability is asked on many page
     * renders; a dead worker must not slow them down — the probe has a 3 s timeout).
     */
    public function health(bool $fresh = false): WorkerHealthData
    {
        if (! $this->isConfigured()) {
            return WorkerHealthData::unreachable((string) __('ai::providers.worker.not_configured'));
        }

        $key = 'ai:worker:health:'.sha1($this->baseUrl().'|'.$this->secret());

        if (! $fresh && is_array($cached = Cache::get($key))) {
            return WorkerHealthData::fromStored($cached);
        }

        try {
            $health = WorkerHealthData::fromResponse($this->json(fn (): Response => $this->request(min(5, $this->timeout()), retry: false)->get('/health')));
        } catch (AiRequestException $exception) {
            $health = WorkerHealthData::unreachable((string) ($exception->detail ?? $exception->getMessage()));
        }

        Cache::put($key, $health->toStored(), self::HEALTH_CACHE_SECONDS);

        return $health;
    }

    /**
     * Candidate offers of a product from the country's trusted retailers (search + fetch +
     * parse). Slow: queued jobs only.
     *
     * @param  list<string>  $domains
     */
    public function searchPrices(string $query, ?string $country, array $domains, ?string $gtin = null, ?string $model = null, int $maxResults = 12): PriceSearchResultData
    {
        $body = array_filter([
            'query' => mb_substr($query, 0, 300),
            'country' => $country !== null ? strtoupper($country) : null,
            'domains' => array_values(array_slice($domains, 0, 100)),
            'gtin' => $gtin,
            'model' => $model !== null ? mb_substr($model, 0, 120) : null,
            'max_results' => max(1, min(30, $maxResults)),
        ], static fn (mixed $value): bool => $value !== null);

        return PriceSearchResultData::fromResponse($this->json(fn (): Response => $this->request($this->longTimeout(), retry: false)->asJson()->post('/v1/price-search', $body)));
    }

    /**
     * CLIP vector of one image — short enough to run inside a request (storefront search
     * by photo), bounded by `timeout`.
     */
    public function embedImage(string $binary, string $mime): ImageEmbeddingData
    {
        if ($binary === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Empty image.');
        }

        $extension = explode('/', $mime)[1] ?? 'jpg';
        $json = $this->json(fn (): Response => $this->request($this->timeout())->attach('image', $binary, 'image.'.$extension, ['Content-Type' => $mime])->post('/v1/embeddings/image'));
        $vector = array_values(array_map(static fn (mixed $value): float => (float) $value, array_filter((array) ($json['vector'] ?? []), 'is_numeric')));

        if ($vector === [] || ! is_string($json['model'] ?? null)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No vector returned.');
        }

        return new ImageEmbeddingData($vector, $json['model']);
    }

    /**
     * Credentials of an action's AI provider for a worker endpoint that needs one
     * (decision #215 / #69: the worker never stores provider keys). Read from the
     * Admin › Integrations › AI settings (decrypted here), sent in the request body over
     * localhost + X-Worker-Secret, used in memory by the worker and masked in its logs.
     * No endpoint needs one today (scraper and CLIP run locally).
     *
     * @return array{provider: string, base_url: string, api_key: string|null, model: string}
     */
    public static function providerCredentials(AiProviderConfig $config): array
    {
        return ['provider' => $config->provider->value, 'base_url' => $config->baseUrl, 'api_key' => $config->apiKey, 'model' => $config->model];
    }

    /**
     * A new random shared secret (Admin › "Generate new secret"; copied to worker.env).
     */
    public static function newSecret(): string
    {
        return Str::random(48);
    }

    private function timeout(): int
    {
        return max(2, (int) (config('ai.providers.local.timeout') ?: 20));
    }

    private function longTimeout(): int
    {
        return max(30, (int) (config('ai.providers.local.long_timeout') ?: 300));
    }

    private function request(int $timeout, bool $retry = true): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new AiRequestException(AiErrorType::NotConfigured, (string) __('ai::providers.worker.not_configured'));
        }

        $request = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->withHeaders(['X-Worker-Secret' => (string) $this->secret()])
            ->connectTimeout(3)
            ->timeout($timeout);

        return $retry ? $request->retry(
            count(self::RETRY_BACKOFF_MS) + 1,
            static fn (int $attempt): int => self::RETRY_BACKOFF_MS[$attempt - 1] ?? 1200,
            static fn (Throwable $exception): bool => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && in_array($exception->response->status(), [502, 503, 504], true)),
            throw: false,
        ) : $request;
    }

    /**
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     */
    private function json(callable $call): array
    {
        $json = $this->send($call)->json();

        if (! is_array($json)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Worker answer is not JSON.');
        }

        return $json;
    }

    /**
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $exception) {
            throw new AiRequestException(AiErrorType::Unavailable, $exception->getMessage(), $exception);
        }

        if ($response->failed()) {
            $detail = $response->status() === 401 ? (string) __('ai::providers.worker.secret_mismatch') : $response->json('detail');

            throw new AiRequestException(
                AiErrorType::fromResponse($response->status()),
                'Python worker: '.(is_string($detail) ? $detail : 'HTTP '.$response->status()),
            );
        }

        return $response;
    }
}
