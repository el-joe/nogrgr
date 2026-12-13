<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * What the store pays now on a request payment with a deposit: the deposit share or the full
 * amount. Once a deposit is paid the remaining balance is the only choice.
 */
enum PaymentPortion: string
{
    use HasEnumHelpers;

    case Deposit = 'deposit';
    case Full = 'full';
}
