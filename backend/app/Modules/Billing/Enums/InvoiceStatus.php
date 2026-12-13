<?php

namespace App\Modules\Billing\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * unpaid → partially_paid | paid | void · partially_paid → paid · paid → refunded.
 */
enum InvoiceStatus: string
{
    use HasEnumHelpers;

    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Void = 'void';
    case Refunded = 'refunded';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Unpaid => [self::PartiallyPaid, self::Paid, self::Void],
            self::PartiallyPaid => [self::PartiallyPaid, self::Paid],
            self::Paid => [self::Refunded],
            self::Void, self::Refunded => [],
        }, true);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::PartiallyPaid => 'info',
            self::Paid => 'success',
            self::Void => 'neutral',
            self::Refunded => 'danger',
        };
    }
}
