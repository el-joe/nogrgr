<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Status chip of a setup checklist row (Figma 82:100227: Done / Next / Optional;
 * the "Skip for now" chip of the payment step was removed by decision #212).
 */
enum SetupStepState: string
{
    use HasEnumHelpers;

    case Done = 'done';
    case Next = 'next';
    case Pending = 'pending';
    case Optional = 'optional';

    public function isComplete(): bool
    {
        return $this === self::Done;
    }

    /**
     * x-ui::badge tone.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Done => 'success',
            self::Next => 'brand',
            self::Pending, self::Optional => 'neutral',
        };
    }
}
