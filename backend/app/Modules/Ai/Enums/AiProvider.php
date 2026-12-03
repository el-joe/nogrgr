<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * AI providers of the platform (decision #187): OpenAI or a self-hosted
 * OpenAI-compatible FreeLLMAPI gateway for LLM calls, plus (decision #215) the platform's
 * own Python AI worker ("Local") for what runs without an LLM: price-page scraping and
 * CLIP image embeddings (images, voice-over and video stay on OpenAI — client, 2026-12-03). What each one can do is the single capability list below; AiCapabilityMap
 * derives "which provider may serve which action" from it.
 */
enum AiProvider: string
{
    use HasEnumHelpers;

    case OpenAi = 'openai';
    case FreeLlmApi = 'freellmapi';

    /** The Python AI worker (python/, decision #215) — never an LLM. */
    case Local = 'local';

    public function defaultBaseUrl(): string
    {
        return match ($this) {
            self::OpenAi => 'https://api.openai.com/v1',
            self::FreeLlmApi => 'http://localhost:3001/v1',
            self::Local => 'http://127.0.0.1:8017',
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
     * OpenAI always needs a key and the worker its shared secret; a self-hosted gateway
     * may run without one.
     */
    public function requiresApiKey(): bool
    {
        return $this !== self::FreeLlmApi;
    }

    /**
     * The Python worker: called through PythonWorkerClient, never OpenAiCompatibleClient.
     */
    public function isWorker(): bool
    {
        return $this === self::Local;
    }

    /**
     * LLM providers (the connection cards with model slots and the OpenAI-compatible test).
     *
     * @return list<self>
     */
    public static function llm(): array
    {
        return [self::OpenAi, self::FreeLlmApi];
    }

    /**
     * What the provider's API can do. FreeLLMAPI is a chat-completions router (model
     * `auto`, text in / text out): no image generation, speech, web search tool, image
     * input or embeddings. The worker has no chat: it scrapes retailer pages and embeds
     * images (whether each one can run right now is its health report).
     *
     * @return list<AiCapability>
     */
    public function capabilities(): array
    {
        return match ($this) {
            self::OpenAi => [AiCapability::Chat, AiCapability::Vision, AiCapability::WebSearch, AiCapability::ImageGeneration, AiCapability::Speech, AiCapability::Embeddings],
            self::FreeLlmApi => [AiCapability::Chat],
            self::Local => [AiCapability::Scraping, AiCapability::ImageEmbeddings],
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
            self::Local => [],
        };
    }

    /**
     * Option label of the provider in one action's select: the worker names the engine
     * that serves that action ("Python scraper", "Local embeddings (CLIP)").
     */
    public function labelFor(AiAction $action): string
    {
        if ($this !== self::Local) {
            return $this->label();
        }

        $key = 'ai::providers.local_labels.'.$action->value;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $this->label();
    }
}
