<?php

namespace App\Modules\Commerce\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Result of one payment readiness check (Vendor › Settings › Payment readiness).
 * Optional = a nice-to-have that is missing: shown, never counted against the store.
 */
enum ReadinessState: string
{
    use HasEnumHelpers;

    case Ok = 'ok';
    case Attention = 'attention';
    case Optional = 'optional';

    public function tone(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Attention => 'danger',
            self::Optional => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Ok => 'check-circle',
            self::Attention => 'alert-triangle',
            self::Optional => 'info',
        };
    }
}
