<?php

namespace App\Modules\Ai\Services\VideoAds\Voice;

use App\Shared\DTOs\BaseDTO;

/**
 * What to speak: the text, the engine voice, the language (BCP 47 + English name for the
 * delivery instructions), the tone direction and the speed (0.8–1.2×).
 */
final class VoiceOverRequest extends BaseDTO
{
    public function __construct(
        public readonly string $text,
        public readonly string $voice,
        public readonly string $locale,
        public readonly string $language,
        public readonly float $speed = 1.0,
        public readonly ?string $direction = null,
    ) {}
}
