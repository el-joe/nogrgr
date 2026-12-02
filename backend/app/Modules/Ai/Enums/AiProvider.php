<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * AI providers of the platform (decision #187): OpenAI or a self-hosted
 * OpenAI-compatible FreeLLMAPI gateway. What each one can do is the single capability
 * list below; AiCapabilityMap derives "which provider may serve which action" from it.
 */
enum AiProvider: string
{
    use HasEnumHelpers;

    case OpenAi = 'openai';
    case FreeLlmApi = 'freellmapi';

    public function defaultBaseUrl(): string
    {
        return match ($this) {
            self::OpenAi => 'https://api.openai.com/v1',
            self::FreeLlmApi => 'http://localhost:3001/v1',
        };
    }

    /**
     * Default text model (per-task defaults: AiTask::defaultModel()).
     */
    public function defaultModel(): string
    {
        return AiTask::Text->defaultModel($this);
    }

    /**
     * OpenAI always needs a key; a self-hosted gateway may run without one.
     */
    public function requiresApiKey(): bool
    {
        return $this === self::OpenAi;
    }

    /**
     * What the provider's API can do. FreeLLMAPI is a chat-completions router (model
     * `auto`, text in / text out): no image generation, speech, web search tool, image
     * input or embeddings.
     *
     * @return list<AiCapability>
     */
    public function capabilities(): array
    {
        return match ($this) {
            self::OpenAi => AiCapability::cases(),
            self::FreeLlmApi => [AiCapability::Chat],
        };
    }

    public function can(AiCapability $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /**
     * Model slots the admin can set for this provider (Admin › Integrations › AI).
     *
     * @return list<AiTask>
     */
    public function tasks(): array
    {
        return match ($this) {
            self::OpenAi => AiTask::cases(),
            self::FreeLlmApi => [AiTask::Text],
        };
    }
}
