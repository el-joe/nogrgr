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

    /**
     * Why a provider without this capability cannot serve an action (translatable).
     */
    public function missingReason(AiProvider $provider): string
    {
        return (string) __('ai::providers.missing.'.$this->value, ['provider' => $provider->label()]);
    }
}
