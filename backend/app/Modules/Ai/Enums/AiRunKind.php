<?php

namespace App\Modules\Ai\Enums;

use App\Modules\Billing\Enums\PlanLimit;
use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Product AI action whose runs are kept in History (decision #218).
 */
enum AiRunKind: string
{
    use HasEnumHelpers;

    case Social = 'social';
    case Price = 'price';

    /**
     * Plan limit holding how many days the history of this kind is kept (null = forever).
     */
    public function historyLimit(): PlanLimit
    {
        return match ($this) {
            self::Social => PlanLimit::AiSocialHistoryDays,
            self::Price => PlanLimit::AiPriceHistoryDays,
        };
    }

    public function feature(): AiFeature
    {
        return match ($this) {
            self::Social => AiFeature::SocialPost,
            self::Price => AiFeature::PriceFinder,
        };
    }
}
