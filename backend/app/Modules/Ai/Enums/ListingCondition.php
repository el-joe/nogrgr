<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Condition of a retailer listing found by the price finder. Only new items are compared.
 */
enum ListingCondition: string
{
    use HasEnumHelpers;

    case New = 'new';
    case Used = 'used';
    case Refurbished = 'refurbished';
    case Unknown = 'unknown';
}
