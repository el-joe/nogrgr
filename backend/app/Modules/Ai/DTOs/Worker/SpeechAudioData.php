<?php

namespace App\Modules\Ai\DTOs\Worker;

use App\Shared\DTOs\BaseDTO;

/**
 * Spoken audio from the worker's Piper TTS: MP3 when the worker has ffmpeg, else WAV.
 */
final class SpeechAudioData extends BaseDTO
{
    public function __construct(
        public readonly string $binary,
        public readonly string $format,
        public readonly ?string $voice = null,
    ) {}

    public function extension(): string
    {
        return $this->format === 'wav' ? 'wav' : 'mp3';
    }
}
