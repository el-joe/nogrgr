<?php

namespace App\Modules\Ai\Services\Worker;

use App\Modules\Ai\DTOs\Worker\GeneratedImagesData;
use App\Modules\Ai\DTOs\Worker\ImageEmbeddingData;
use App\Modules\Ai\DTOs\Worker\PriceSearchResultData;
use App\Modules\Ai\DTOs\Worker\SpeechAudioData;
use App\Modules\Ai\DTOs\Worker\WorkerHealthData;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Exceptions\AiRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The ONE way Laravel talks to the Python AI worker (python/, decision #215): HTTP to
 * 127.0.0.1, shared secret in `X-Worker-Secret`, typed DTOs back, failures as
 * AiRequestException like every AI provider. Connection from Admin › Integrations › AI ›
 * Python AI worker (config('ai.providers.local.*'), decision #69). Short calls (health,
 * one image embedding) use `timeout`; slow work (scraping, speech, image generation) uses
 * `long_timeout` and is only called from queued jobs on `redis-long`.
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
     * Voice-over with Piper (ar / en voice). Slow: queued jobs only.
     */
    public function speech(string $text, string $language, float $speed = 1.0): SpeechAudioData
    {
        $response = $this->send(fn (): Response => $this->request($this->longTimeout())->asJson()->post('/v1/tts', [
            'text' => mb_substr($text, 0, 4000),
            'language' => str_starts_with(strtolower($language), 'ar') ? 'ar' : 'en',
            'speed' => max(0.5, min(2.0, $speed)),
            'format' => 'mp3',
        ]));

        if ($response->body() === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No audio returned.');
        }

        return new SpeechAudioData($response->body(), (string) ($response->header('X-Audio-Format') ?: 'mp3'), $response->header('X-Voice') ?: null);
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
     * Images from the local ComfyUI (Z-Image Turbo): text to image, or image to image when
     * a reference photo is given. Slow: queued jobs only.
     */
    public function generateImages(string $prompt, int $width, int $height, int $count = 1, ?string $reference = null, string $negative = ''): GeneratedImagesData
    {
        $json = $this->json(fn (): Response => $this->request($this->longTimeout(), retry: false)->asJson()->post('/v1/images/generate', array_filter([
            'prompt' => mb_substr($prompt, 0, 4000),
            'negative' => $negative,
            'width' => max(256, min(2048, $width)),
            'height' => max(256, min(2048, $height)),
            'count' => max(1, min(4, $count)),
            'reference_b64' => $reference !== null ? base64_encode($reference) : null,
        ], static fn (mixed $value): bool => $value !== null)));

        $images = [];

        foreach ((array) ($json['images'] ?? []) as $encoded) {
            $binary = is_string($encoded) ? base64_decode($encoded, true) : false;

            if (is_string($binary) && $binary !== '') {
                $images[] = $binary;
            }
        }

        if ($images === []) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No image returned.');
        }

        return new GeneratedImagesData($images, (string) ($json['model'] ?? 'comfyui'), isset($json['seed']) ? (int) $json['seed'] : null);
    }

    /**
     * "1024x1536" → [1024, 1536] (OpenAI size strings reused by the callers).
     *
     * @return array{0: int, 1: int}
     */
    public static function dimensions(string $size): array
    {
        return preg_match('/^(\d{3,4})x(\d{3,4})$/', $size, $match) === 1 ? [(int) $match[1], (int) $match[2]] : [1024, 1024];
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
            $detail = $response->json('detail');

            throw new AiRequestException(
                AiErrorType::fromResponse($response->status()),
                'Python worker: '.(is_string($detail) ? $detail : 'HTTP '.$response->status()),
            );
        }

        return $response;
    }
}
