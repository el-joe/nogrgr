<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\VideoAdAspect;
use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Shared\DTOs\BaseDTO;

/**
 * The six Ad Studio steps (design 345:11453) as one "Generate": format, length, language,
 * goal, placements; the edited script; voice + speed; the ordered scene images; music +
 * volume; and the ad it re-renders ("Edit & re-render" = a new version).
 */
final class StudioAdData extends BaseDTO
{
    /**
     * @param  list<string>  $placements
     * @param  list<array{role: string, voice: string, text: string}>  $scenes
     * @param  list<string>  $hashtags
     * @param  list<string>  $images
     */
    public function __construct(
        public readonly int $productId,
        public readonly VideoAdFormat $format,
        public readonly VideoAdAspect $aspect,
        public readonly int $duration,
        public readonly string $locale,
        public readonly VideoAdGoal $goal,
        public readonly array $placements,
        public readonly array $scenes,
        public readonly bool $scriptEdited,
        public readonly ?string $headline,
        public readonly ?string $caption,
        public readonly array $hashtags,
        public readonly ?string $voiceId,
        public readonly string $voiceLocale,
        public readonly float $voiceSpeed,
        public readonly array $images,
        public readonly ?string $musicTrack,
        public readonly int $musicVolume,
        public readonly ?int $parentId,
    ) {}
}
