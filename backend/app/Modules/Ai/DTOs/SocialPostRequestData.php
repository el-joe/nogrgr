<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Enums\SocialTone;
use App\Shared\DTOs\BaseDTO;

/**
 * One "Generate social media posts" request of a product: the platforms and store
 * languages to write for, the tone, whether hashtags / emojis are wanted, whether an AI
 * image is wanted and whether it starts from the product photo (decision #218).
 */
final class SocialPostRequestData extends BaseDTO
{
    /**
     * @param  list<SocialPlatform>  $platforms
     * @param  list<string>  $locales
     */
    public function __construct(
        public readonly array $platforms,
        public readonly array $locales,
        public readonly bool $withImage = false,
        public readonly SocialTone $tone = SocialTone::Friendly,
        public readonly bool $hashtags = true,
        public readonly bool $useReference = true,
    ) {}

    /**
     * Settings kept with the run in History ("Reuse settings").
     *
     * @return array{platforms: list<string>, locales: list<string>, with_image: bool, tone: string, hashtags: bool, use_reference: bool}
     */
    public function settings(): array
    {
        return [
            'platforms' => array_map(static fn (SocialPlatform $platform): string => $platform->value, $this->platforms),
            'locales' => $this->locales,
            'with_image' => $this->withImage,
            'tone' => $this->tone->value,
            'hashtags' => $this->hashtags,
            'use_reference' => $this->useReference,
        ];
    }
}
