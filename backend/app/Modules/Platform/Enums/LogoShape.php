<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Corner shape of a text logo's background (old project: rectangle = 8px, rounded = pill).
 */
enum LogoShape: string
{
    use HasEnumHelpers;

    case Rectangle = 'rectangle';
    case Rounded = 'rounded';

    public function radius(): string
    {
        return $this === self::Rounded ? '999px' : '8px';
    }
}
