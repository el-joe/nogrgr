<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Model slot of a provider (Admin › Integrations › AI, decision #187): each AI action
 * runs on the model of its task, so translation, web search or images can each use the
 * model that fits. Defaults follow the provider's current documentation (checked
 * 2026-12-03); every slot is editable in the admin.
 */
enum AiTask: string
{
    use HasEnumHelpers;

    case Text = 'text';
    case Translation = 'translation';
    case Vision = 'vision';
    case Search = 'search';
    case Image = 'image';
    case Tts = 'tts';
    case Embedding = 'embedding';

    /**
     * Key under config('ai.providers.<provider>') and suffix of the settings field.
     */
    public function configKey(): string
    {
        return $this === self::Text ? 'model' : $this->value.'_model';
    }

    public function defaultModel(AiProvider $provider): string
    {
        if ($provider === AiProvider::FreeLlmApi) {
            return 'auto';
        }

        // The worker's engines (decision #215): recorded on usage rows and embedding indexes.
        if ($provider === AiProvider::Local) {
            return match ($this) {
                self::Image => 'comfyui-z-image-turbo',
                self::Tts => 'piper',
                self::Vision, self::Embedding => 'clip-vit-b-32',
                self::Search => 'scraper',
                default => 'local',
            };
        }

        return match ($this) {
            self::Text, self::Translation, self::Vision => 'gpt-6-luna',
            self::Search => 'gpt-6.2-astra',
            self::Image => 'gpt-image-2.5-flare',
            self::Tts => 'gpt-4o-mini-tts',
            self::Embedding => 'text-embedding-3-small',
        };
    }
}
