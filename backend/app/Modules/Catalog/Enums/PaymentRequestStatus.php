<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Payment request on a manufacturing / brand request; settled through its Billing invoice.
 * pending → partially_paid (deposit paid) → paid · pending → paid | cancelled.
 */
enum PaymentRequestStatus: string
{
    use HasEnumHelpers;

    case Pending = 'pending';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::PartiallyPaid => 'info',
            self::Paid => 'success',
            self::Cancelled => 'neutral',
        };
    }
}
