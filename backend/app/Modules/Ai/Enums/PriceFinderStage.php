<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Step of a running price fetch, shown as progress in the product modal.
 */
enum PriceFinderStage: string
{
    use HasEnumHelpers;

    case Identify = 'identify';
    case Search = 'search';
    case Validate = 'validate';

    public function progress(): int
    {
        return match ($this) {
            self::Identify => 15,
            self::Search => 45,
            self::Validate => 85,
        };
    }
}
