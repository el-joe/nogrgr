<?php

namespace App\Modules\Affiliates\Support;

use App\Modules\Affiliates\Repositories\Contracts\AffiliateRepositoryContract;
use App\Modules\Affiliates\Repositories\Contracts\PayoutRequestRepositoryContract;
use App\Modules\Identity\Models\Admin;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar, Affiliates group (central tables):
 *   "affiliates.accounts" partner sign-ups waiting for activation (pending);
 *   "affiliates.payouts"  payout requests waiting for an admin (pending).
 * Conversions approve themselves when the referred store pays, so they get no badge.
 */
final class AffiliatesBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly AffiliateRepositoryContract $affiliates,
        private readonly PayoutRequestRepositoryContract $payoutRequests,
    ) {}

    public function surface(): string
    {
        return 'admin';
    }

    public function counts(?Authenticatable $user): array
    {
        if (! $user instanceof Admin) {
            return [];
        }

        $counts = [];

        if ($user->can('affiliates.view')) {
            $counts['affiliates.accounts'] = $this->affiliates->countPending();
        }

        if ($user->can('affiliates.payouts.view')) {
            $counts['affiliates.payouts'] = $this->payoutRequests->countPending();
        }

        return $counts;
    }
}
