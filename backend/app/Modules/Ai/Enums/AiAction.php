<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Every AI action of the platform (decision #187). Each one has its own provider setting
 * (Admin › Integrations › AI › "Provider per action"), resolved only through
 * AiClientFactory. `requires()` is what the provider must be able to do; `task()` picks
 * the model slot.
 */
enum AiAction: string
{
    use HasEnumHelpers;

    /** "Translate with AI" of one product (preview → apply, regenerate). */
    case ProductTranslation = 'product_translation';

    /** Per-field / single-key translations and text suggestions (admin + vendor). */
    case CustomTranslation = 'custom_translation';

    /** Translation run of a store (whole store or selected parts), weekly deltas. */
    case StoreTranslation = 'store_translation';

    /** Admin language runs: central catalogue + static keys. */
    case AdminTranslation = 'admin_translation';
    case SocialCaption = 'social_caption';
    case SocialImage = 'social_image';
    case AdScript = 'ad_script';
    case AdImages = 'ad_images';
    case AdVoiceOver = 'ad_voice_over';
    case AiLogo = 'ai_logo';

    /** Price data — search source: OpenAI web search or the Python scraper (decision #215). */
    case PriceSearch = 'price_search';

    /**
     * Price data — match & validate: the LLM that picks the scraper's candidate offers
     * that are this exact product (decision #215). With "OpenAI web search" as the search
     * source, OpenAI searches and matches in one call and this provider is not used.
     */
    case PriceFinder = 'price_finder';
    case ImageSearch = 'image_search';

    /**
     * What the provider must be able to do: the first set of requirementSets() (the
     * action's native way; used for the "cannot" reason).
     *
     * @return list<AiCapability>
     */
    public function requires(): array
    {
        return $this->requirementSets()[0];
    }

    /**
     * Alternative ways to serve the action: a provider supports it when it can do every
     * capability of one set. Image search = image understanding + text embeddings (OpenAI)
     * or image embeddings (CLIP on the worker); price search = the web search tool
     * (OpenAI) or the scraper (worker).
     *
     * @return non-empty-list<list<AiCapability>>
     */
    public function requirementSets(): array
    {
        return match ($this) {
            self::ProductTranslation, self::CustomTranslation, self::StoreTranslation, self::AdminTranslation,
            self::SocialCaption, self::AdScript, self::PriceFinder => [[AiCapability::Chat]],
            self::SocialImage, self::AdImages, self::AiLogo => [[AiCapability::ImageGeneration]],
            self::AdVoiceOver => [[AiCapability::Speech]],
            self::PriceSearch => [[AiCapability::WebSearch], [AiCapability::Scraping]],
            self::ImageSearch => [[AiCapability::Vision, AiCapability::Embeddings], [AiCapability::ImageEmbeddings]],
        };
    }

    public function task(): AiTask
    {
        return match ($this) {
            self::ProductTranslation, self::CustomTranslation, self::StoreTranslation, self::AdminTranslation => AiTask::Translation,
            self::SocialCaption, self::AdScript => AiTask::Text,
            self::SocialImage, self::AdImages, self::AiLogo => AiTask::Image,
            self::AdVoiceOver => AiTask::Tts,
            self::PriceFinder => AiTask::Text,
            self::PriceSearch => AiTask::Search,
            self::ImageSearch => AiTask::Vision,
        };
    }

    /**
     * Provider used until the admin saves one (the free gateway for small text jobs,
     * OpenAI for everything else).
     */
    public function defaultProvider(): AiProvider
    {
        return match ($this) {
            self::ProductTranslation, self::CustomTranslation, self::AdminTranslation => AiProvider::FreeLlmApi,
            default => AiProvider::OpenAi,
        };
    }

    /**
     * Group heading on the settings page.
     */
    public function group(): string
    {
        return match ($this) {
            self::ProductTranslation, self::CustomTranslation, self::StoreTranslation, self::AdminTranslation => 'translation',
            self::SocialCaption, self::AdScript => 'content',
            self::SocialImage, self::AdImages, self::AdVoiceOver, self::AiLogo => 'media',
            self::PriceSearch, self::PriceFinder, self::ImageSearch => 'search',
        };
    }

    public function settingKey(): string
    {
        return 'action_'.$this->value.'_provider';
    }

    public function configPath(): string
    {
        return 'ai.actions.'.$this->value;
    }

    public function description(): string
    {
        return (string) __('ai::providers.actions.'.$this->value);
    }
}
