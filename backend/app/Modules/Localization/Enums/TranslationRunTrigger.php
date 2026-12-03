<?php

namespace App\Modules\Localization\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Why a store translation run exists: the paid language purchase (full run, switches the
 * language on), the weekly delta (only new / changed content of an already bought
 * language; never switches a language on, owners hear only about failures) or a custom
 * run the store started for its own content (decision #199: paid at the admin's price per
 * language run, or free at price 0; never switches a language on).
 */
enum TranslationRunTrigger: string
{
    use HasEnumHelpers;

    case Purchase = 'purchase';
    case Delta = 'delta';
    case Custom = 'custom';
}
