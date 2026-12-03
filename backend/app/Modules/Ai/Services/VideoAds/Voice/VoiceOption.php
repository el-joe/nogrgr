<?php

namespace App\Modules\Ai\Services\VideoAds\Voice;

use App\Modules\Ai\Enums\VideoAdVoice;
use App\Shared\DTOs\BaseDTO;

/**
 * One voice card of step 3: engine voice id, gender (kept on the ad row as
 * VideoAdVoice for the library) and a translated style ("Warm", "Deep" …).
 */
final class VoiceOption extends BaseDTO
{
    public function __construct(
        public readonly string $id,
        public readonly VideoAdVoice $gender,
        public readonly string $style,
    ) {}

    public function name(): string
    {
        return ucfirst($this->id);
    }

    /**
     * @return array{id: string, name: string, gender: string, style: string, description: string}
     */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name(),
            'gender' => $this->gender->value,
            'style' => $this->style,
            'description' => (string) __('ai::ad_studio.studio.voice.description', ['style' => $this->style, 'gender' => __('ai::ad_studio.studio.voice.genders.'.$this->gender->value)]),
        ];
    }
}
