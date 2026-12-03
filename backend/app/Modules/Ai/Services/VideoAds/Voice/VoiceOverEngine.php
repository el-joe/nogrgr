<?php

namespace App\Modules\Ai\Services\VideoAds\Voice;

use App\Modules\Ai\Exceptions\AiRequestException;
use Illuminate\Container\Attributes\Bind;

/**
 * Voice-over engine of the Ad Studio (step 3 voice cards + samples, VideoAdGenerator).
 * Today: OpenAiSpeechVoiceOver (`/v1/audio/speech`, model from Admin › Integrations › AI,
 * default gpt-4o-mini-tts). OpenAI shuts every speech-endpoint model down on 6 January
 * 2027; a Realtime-API engine (gpt-realtime-2.1-mini) is added by implementing this
 * interface and changing the binding below — the studio, the job and the UI only talk to
 * this contract (decision #219).
 */
#[Bind(OpenAiSpeechVoiceOver::class)]
interface VoiceOverEngine
{
    /** Null when the engine can speak now, else the translated reason (disabled step). */
    public function unavailableReason(): ?string;

    /** Short engine label for the step note, e.g. "OpenAI TTS (gpt-4o-mini-tts)". */
    public function label(): string;

    /**
     * Voices offered on the voice cards (first five are shown).
     *
     * @return list<VoiceOption>
     */
    public function voices(): array;

    public function hasVoice(string $id): bool;

    /**
     * MP3 bytes of the spoken text.
     *
     * @throws AiRequestException
     */
    public function speak(VoiceOverRequest $request): string;
}
