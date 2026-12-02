<?php

namespace App\Modules\Affiliates\DTOs;

use App\Modules\Affiliates\Enums\RateType;
use App\Shared\DTOs\BaseDTO;

/**
 * ADM-060c: referral cookie days, default commission (type + value: basis points for
 * percentage, USD cents for fixed) and minimum payout (USD cents).
 */
final class ProgramSettingsData extends BaseDTO
{
    public function __construct(
        public readonly int $cookieDays,
        public readonly RateType $defaultCommissionType,
        public readonly int $defaultCommissionValue,
        public readonly int $minPayoutCents,
    ) {}
}
