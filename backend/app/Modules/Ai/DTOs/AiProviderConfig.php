<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\AiProvider;
use App\Modules\Ai\Enums\AiTask;
use App\Shared\DTOs\BaseDTO;

/**
 * Connection of one OpenAI-compatible provider with the model of one task, read from
 * config('ai.providers.*') (overlaid from Admin › Integrations › AI, decision #69).
 */
final class AiProviderConfig extends BaseDTO
{
    public function __construct(
        public readonly AiProvider $provider,
        public readonly string $baseUrl,
        public readonly ?string $apiKey,
        public readonly string $model,
        public readonly int $timeout = 60,
    ) {}

    public static function fromConfig(AiProvider $provider, AiTask $task = AiTask::Text, ?int $timeout = null): self
    {
        $config = (array) config('ai.providers.'.$provider->value, []);
        $key = $config['api_key'] ?? null;

        return new self(
            provider: $provider,
            baseUrl: rtrim((string) ($config['base_url'] ?? '') ?: $provider->defaultBaseUrl(), '/'),
            apiKey: is_string($key) && $key !== '' ? $key : null,
            model: self::model($provider, $task),
            timeout: $timeout ?? (int) ($config['timeout'] ?? config('ai.timeout', 60)),
        );
    }

    /**
     * Model of a task: the saved slot, else the documented default. A provider without
     * that slot (FreeLLMAPI) uses its one model.
     */
    public static function model(AiProvider $provider, AiTask $task): string
    {
        if ($provider->isWorker()) {
            return $task->defaultModel($provider);
        }

        $config = (array) config('ai.providers.'.$provider->value, []);
        $task = in_array($task, $provider->tasks(), true) ? $task : AiTask::Text;
        $model = (string) ($config[$task->configKey()] ?? '');

        return $model !== '' ? $model : $task->defaultModel($provider);
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && ($this->apiKey !== null || ! $this->provider->requiresApiKey());
    }
}
