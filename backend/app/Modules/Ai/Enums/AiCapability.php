<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * One thing a provider API can do. An AI action needs one or more of them
 * (AiAction::requires()); a provider offers some (AiProvider::capabilities()).
 */
enum AiCapability: string
{
    use HasEnumHelpers;

    case Chat = 'chat';
    case Vision = 'vision';
    case WebSearch = 'web_search';
    case ImageGeneration = 'image_generation';
    case Speech = 'speech';
    case Embeddings = 'embeddings';

    /** Decision #215 (Python worker): search + fetch + parse retailer pages. */
    case Scraping = 'scraping';

    /** Decision #215 (Python worker): an image straight to a vector (CLIP). */
    case ImageEmbeddings = 'image_embeddings';

    /**
     * Key of the capability in the worker's /health report (null = not a worker capability).
     */
    public function workerKey(): ?string
    {
        return match ($this) {
            self::Scraping => 'scraper',
            self::Speech => 'tts',
            self::ImageEmbeddings => 'image_embeddings',
            self::ImageGeneration => 'image_generation',
            default => null,
        };
    }

    /**
     * Why a provider without this capability cannot serve an action (translatable).
     */
    public function missingReason(AiProvider $provider): string
    {
        return (string) __('ai::providers.missing.'.$this->value, ['provider' => $provider->label()]);
    }
}
