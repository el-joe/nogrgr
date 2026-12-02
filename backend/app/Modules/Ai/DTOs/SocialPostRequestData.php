<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\SocialPlatform;
use App\Shared\DTOs\BaseDTO;

/**
 * One "Generate social media posts" request of a product: the platforms and store
 * languages to write for, and whether an AI image is wanted.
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
    ) {}
}
