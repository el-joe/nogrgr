<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\DTOs\AiProviderConfig;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Exceptions\AiRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Minimal HTTP client for any OpenAI-compatible API (OpenAI, FreeLLMAPI): chat
 * completions, Responses (web search + structured output), images, speech, embeddings
 * and the model list. Retries 429/5xx with backoff, then maps failures to AiErrorType.
 * Built only by AiClientFactory (decision #185) with the model of the action's task.
 *
 * Model generations differ on sampling parameters (newer OpenAI models reject
 * `temperature` and want `max_completion_tokens`): when the provider answers 400 naming
 * one of those parameters, the call is repeated once without / with the renamed one.
 */
final class OpenAiCompatibleClient
{
    /**
     * Backoff between attempts on 429 / 5xx / connection errors (ms).
     *
     * @var list<int>
     */
    public const RETRY_BACKOFF_MS = [500, 1500];

    /**
     * Tokens reported by the provider since this client was built.
     *
     * @var array{prompt: int, completion: int}
     */
    private array $usage = ['prompt' => 0, 'completion' => 0];

    public function __construct(private readonly AiProviderConfig $config) {}

    /**
     * @return array{prompt: int, completion: int}
     */
    public function tokenUsage(): array
    {
        return $this->usage;
    }

    public function config(): AiProviderConfig
    {
        return $this->config;
    }

    /**
     * @param  list<array{role: string, content: mixed}>  $messages
     * @param  array<string, mixed>  $options  extra body fields (temperature, response_format…)
     * @return array<string, mixed> decoded response
     */
    public function chat(array $messages, array $options = []): array
    {
        $this->guardConfigured();

        $response = $this->adaptive($options, fn (array $options): array => $this->send(fn (PendingRequest $request): Response => $request->post('/chat/completions', [
            'model' => $this->config->model,
            'messages' => $messages,
            ...$options,
        ])));

        $this->usage['prompt'] += (int) data_get($response, 'usage.prompt_tokens', 0);
        $this->usage['completion'] += (int) data_get($response, 'usage.completion_tokens', 0);

        return $response;
    }

    /**
     * Content of the first choice of a chat completion.
     *
     * @param  list<array{role: string, content: mixed}>  $messages
     * @param  array<string, mixed>  $options
     */
    public function complete(array $messages, array $options = []): string
    {
        $content = data_get($this->chat($messages, $options), 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Empty completion.');
        }

        return $content;
    }

    /**
     * Embedding vector of one text (POST /embeddings; OpenAI-only tools, image search).
     *
     * @return list<float>
     */
    public function embedding(string $input, string $model, ?int $dimensions = null): array
    {
        $this->guardConfigured();

        $response = $this->send(fn (PendingRequest $request): Response => $request->post('/embeddings', array_filter(['model' => $model, 'input' => $input, 'dimensions' => $dimensions], static fn (mixed $value): bool => $value !== null)));
        $this->usage['prompt'] += (int) data_get($response, 'usage.prompt_tokens', 0);
        $vector = data_get($response, 'data.0.embedding');

        if (! is_array($vector) || $vector === []) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Embedding missing.');
        }

        return array_values(array_map(static fn (mixed $value): float => (float) $value, $vector));
    }

    /**
     * One OpenAI Responses API call (POST /responses): built-in tools such as
     * `web_search`, image input and structured output (`text.format` json_schema).
     *
     * @param  string|list<array<string, mixed>>  $input  text, or message items (input_text / input_image parts)
     * @param  array<string, mixed>  $options  tools, text, include, reasoning…
     * @return array{text: string, citations: list<array{url: string, title: string}>, raw: array<string, mixed>}
     */
    public function responses(string|array $input, array $options = []): array
    {
        $this->guardConfigured();

        $response = $this->adaptive($options, fn (array $options): array => $this->send(fn (PendingRequest $request): Response => $request->post('/responses', [
            'model' => $this->config->model,
            'input' => $input,
            ...$options,
        ])));
        $this->usage['prompt'] += (int) data_get($response, 'usage.input_tokens', 0);
        $this->usage['completion'] += (int) data_get($response, 'usage.output_tokens', 0);

        $text = '';
        $citations = [];

        foreach ((array) ($response['output'] ?? []) as $item) {
            foreach (is_array($item) ? (array) ($item['content'] ?? []) : [] as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (($part['type'] ?? null) === 'refusal') {
                    throw new AiRequestException(AiErrorType::InvalidResponse, 'Refused: '.mb_substr((string) ($part['refusal'] ?? ''), 0, 200));
                }

                if (($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];

                    foreach ((array) ($part['annotations'] ?? []) as $annotation) {
                        if (is_array($annotation) && ($annotation['type'] ?? null) === 'url_citation' && is_string($annotation['url'] ?? null)) {
                            $citations[$annotation['url']] = ['url' => $annotation['url'], 'title' => (string) ($annotation['title'] ?? '')];
                        }
                    }
                }
            }

            // Sources the search tool consulted (include: web_search_call.action.sources).
            foreach (is_array($item) && ($item['type'] ?? null) === 'web_search_call' ? (array) data_get($item, 'action.sources', []) : [] as $source) {
                if (is_array($source) && is_string($source['url'] ?? null)) {
                    $citations[$source['url']] ??= ['url' => $source['url'], 'title' => (string) ($source['title'] ?? '')];
                }
            }
        }

        if ($text === '' && is_string($response['output_text'] ?? null)) {
            $text = $response['output_text'];
        }

        if (($response['status'] ?? 'completed') === 'incomplete') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Incomplete response: '.(string) data_get($response, 'incomplete_details.reason', 'unknown'));
        }

        if (trim($text) === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Empty response.');
        }

        return ['text' => $text, 'citations' => array_values($citations), 'raw' => $response];
    }

    /**
     * Output text of a Responses API call.
     *
     * @param  string|list<array<string, mixed>>  $input
     * @param  array<string, mixed>  $options
     */
    public function respond(string|array $input, array $options = []): string
    {
        return $this->responses($input, $options)['text'];
    }

    /**
     * Generated images as raw binary PNG strings (POST /images/generations; AI logo).
     *
     * @return list<string>
     */
    public function images(string $prompt, string $model, int $count = 1, string $size = '1024x1024'): array
    {
        $this->guardConfigured();

        $body = ['model' => $model, 'prompt' => $prompt, 'n' => $count, 'size' => $size];

        $response = $this->send(fn (PendingRequest $request): Response => $request->post('/images/generations', $body));
        $this->usage['prompt'] += (int) data_get($response, 'usage.input_tokens', 0);
        $this->usage['completion'] += (int) data_get($response, 'usage.output_tokens', 0);

        $images = [];

        foreach ((array) data_get($response, 'data', []) as $item) {
            $binary = is_array($item) && is_string($item['b64_json'] ?? null) ? base64_decode($item['b64_json'], true) : false;

            if (is_string($binary) && $binary !== '') {
                $images[] = $binary;
            }
        }

        if ($images === []) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No image returned.');
        }

        return $images;
    }

    /**
     * One image generated from a reference photo (POST /images/edits, multipart; video ad
     * scenes that must show the real product). Raw binary PNG.
     */
    public function editImage(string $reference, string $mime, string $prompt, string $model, string $size = '1024x1024'): string
    {
        $this->guardConfigured();

        $response = $this->dispatch(fn (PendingRequest $request): Response => $request
            ->attach('image', $reference, 'product.'.(explode('/', $mime)[1] ?? 'png'), ['Content-Type' => $mime])
            ->post('/images/edits', ['model' => $model, 'prompt' => $prompt, 'n' => 1, 'size' => $size]), asJson: false)->json();

        $this->usage['prompt'] += (int) data_get($response, 'usage.input_tokens', 0);
        $this->usage['completion'] += (int) data_get($response, 'usage.output_tokens', 0);
        $b64 = data_get($response, 'data.0.b64_json');
        $binary = is_string($b64) ? base64_decode($b64, true) : false;

        if (! is_string($binary) || $binary === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No image returned.');
        }

        return $binary;
    }

    /**
     * Spoken audio of a text (POST /audio/speech, MP3 bytes; video ad voice-over).
     */
    public function speech(string $text, string $voice, string $model, ?string $instructions = null): string
    {
        $this->guardConfigured();

        $body = array_filter(['model' => $model, 'input' => $text, 'voice' => $voice, 'response_format' => 'mp3', 'instructions' => $instructions], static fn (mixed $value): bool => $value !== null);
        $audio = $this->dispatch(fn (PendingRequest $request): Response => $request->accept('audio/mpeg')->post('/audio/speech', $body))->body();

        if ($audio === '') {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'No audio returned.');
        }

        return $audio;
    }

    /**
     * Model ids the key can use (connection test).
     *
     * @return list<string>
     */
    public function models(): array
    {
        $this->guardConfigured();

        $payload = $this->send(fn (PendingRequest $request): Response => $request->get('/models'));
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Model list missing.');
        }

        return array_values(array_filter(array_map(static fn (mixed $model): ?string => is_array($model) && is_string($model['id'] ?? null) ? $model['id'] : null, $data)));
    }

    /**
     * Runs a call; when the provider rejects a sampling parameter this model generation
     * does not take (400 naming `temperature` / `max_tokens`), repeats it once without it
     * (`max_tokens` → `max_completion_tokens`).
     *
     * @param  array<string, mixed>  $options
     * @param  callable(array<string, mixed>): array<string, mixed>  $call
     * @return array<string, mixed>
     */
    private function adaptive(array $options, callable $call): array
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return $call($options);
            } catch (AiRequestException $exception) {
                $param = $exception->param;

                if ($attempt >= 2 || ! in_array($param, ['temperature', 'max_tokens', 'top_p'], true) || ! array_key_exists($param, $options)) {
                    throw $exception;
                }

                if ($param === 'max_tokens') {
                    $options['max_completion_tokens'] = $options['max_tokens'];
                }

                unset($options[$param]);
            }
        }
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        $json = $this->dispatch($call, asJson: true)->json();

        if (! is_array($json)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Response is not JSON.');
        }

        return $json;
    }

    /**
     * Sends with retries and maps failures to AiRequestException; the successful raw response.
     *
     * @param  callable(PendingRequest): Response  $call
     */
    private function dispatch(callable $call, bool $asJson = true): Response
    {
        $request = Http::baseUrl($this->config->baseUrl)
            ->acceptJson()
            ->timeout($this->config->timeout)
            ->retry(
                count(self::RETRY_BACKOFF_MS) + 1,
                static fn (int $attempt): int => self::RETRY_BACKOFF_MS[$attempt - 1] ?? 1500,
                static fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && in_array($exception->response->status(), [429, 500, 502, 503, 504], true)
                        && $exception->response->json('error.code') !== 'insufficient_quota'),
                throw: false,
            );

        if ($asJson) {
            $request = $request->asJson();
        }

        if ($this->config->apiKey !== null) {
            $request = $request->withToken($this->config->apiKey);
        }

        try {
            $response = $call($request);
        } catch (ConnectionException $exception) {
            throw new AiRequestException(AiErrorType::Unavailable, $exception->getMessage(), $exception);
        }

        if ($response->failed()) {
            $code = $response->json('error.code');

            throw new AiRequestException(
                AiErrorType::fromResponse($response->status(), is_string($code) ? $code : null),
                is_string($response->json('error.message')) ? $response->json('error.message') : 'HTTP '.$response->status(),
                param: $response->status() === 400 && is_string($response->json('error.param')) ? $response->json('error.param') : null,
            );
        }

        return $response;
    }

    private function guardConfigured(): void
    {
        if ($this->config->baseUrl === '' || ($this->config->provider->requiresApiKey() && $this->config->apiKey === null)) {
            throw new AiRequestException(AiErrorType::NotConfigured);
        }
    }
}
