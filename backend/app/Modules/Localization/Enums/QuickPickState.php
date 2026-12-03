<?php

namespace App\Modules\Localization\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Admin countries list filter: store setup quick picks or the rest (decision #203).
 */
enum QuickPickState: string
{
    use HasEnumHelpers;

    case QuickPick = 'quick_pick';
    case Regular = 'regular';
}
