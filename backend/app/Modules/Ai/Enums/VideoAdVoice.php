<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Step 2 "People and voice": voice-over of the ad (OpenAI text-to-speech voice) or none
 * (on-screen captions only).
 */
enum VideoAdVoice: string
{
    use HasEnumHelpers;

    case None = 'none';
    case Female = 'female';
    case Male = 'male';

    /**
     * OpenAI TTS voice id (null = no voice-over). The speech guide (checked 2026-12-03)
     * recommends `marin` / `cedar` for the best quality; the older `tts-1*` models only
     * know the original nine voices, so they keep `nova` / `onyx`.
     */
    public function openAiVoice(?string $model = null): ?string
    {
        $legacy = $model !== null && str_starts_with($model, 'tts-1');

        return match ($this) {
            self::None => null,
            self::Female => $legacy ? 'nova' : 'marin',
            self::Male => $legacy ? 'onyx' : 'cedar',
        };
    }
}
