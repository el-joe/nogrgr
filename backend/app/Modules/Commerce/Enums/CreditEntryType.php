<?php

namespace App\Modules\Commerce\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Why a store-credit ledger entry exists (Account › Credit balance). The sign of the
 * entry's amount says credit (+) or debit (-).
 */
enum CreditEntryType: string
{
    use HasEnumHelpers;

    case Refund = 'refund';
    case Promotion = 'promotion';
    case Adjustment = 'adjustment';
    case OrderPayment = 'order_payment';
}
