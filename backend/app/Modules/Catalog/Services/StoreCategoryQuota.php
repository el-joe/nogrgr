<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Services\EffectivePlanLimits;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Exceptions\RequestRuleException;
use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use App\Modules\Catalog\Repositories\Contracts\TenantChangeRequestRepositoryContract;
use App\Modules\Platform\Models\Tenant;

/**
 * The plan's PlanLimit::Categories quota of a store (decision #201) — one rule for sign-up,
 * the plan's "All categories" access (includesAll()), the vendor change requests (Vendor › Categories, Settings › General / onboarding step) and
 * the admin approval:
 *  - count = distinct top-level selling category ids (count());
 *  - limit = the store's effective quota (admin override, else the current plan); null or
 *    0 = unlimited (normalizeLimit(), the old `categories_count = 0` rule);
 *  - a change that ADDS categories must end within the limit; removing is always allowed;
 *    a store over its limit (plan downgraded) keeps its categories but cannot add more;
 *  - the pending request's additions count as used (projected()).
 */
class StoreCategoryQuota
{
    public function __construct(
        private readonly EffectivePlanLimits $limits,
        private readonly TenantChangeRequestRepositoryContract $changes,
    ) {}

    /**
     * The counting rule: distinct positive category ids.
     *
     * @param  array<int, mixed>  $ids
     */
    public static function count(array $ids): int
    {
        return count(self::ids($ids));
    }

    /**
     * Null and 0 (or less) mean unlimited.
     */
    public static function normalizeLimit(?int $limit): ?int
    {
        return $limit !== null && $limit > 0 ? $limit : null;
    }

    /**
     * Whether moving from `$current` to `$requested` is allowed under `$limit`: no additions,
     * unlimited, or the resulting count fits.
     *
     * @param  array<int, mixed>  $current
     * @param  array<int, mixed>  $requested
     */
    public static function allows(array $current, array $requested, ?int $limit): bool
    {
        $limit = self::normalizeLimit($limit);
        $added = array_diff(self::ids($requested), self::ids($current));

        return $added === [] || $limit === null || self::count($requested) <= $limit;
    }

    public static function message(int $limit): string
    {
        return (string) trans_choice('catalog::category_quota.limit', $limit, ['count' => $limit]);
    }

    public function limitFor(Tenant $tenant): ?int
    {
        return self::normalizeLimit($this->limits->for(PlanLimit::Categories, (int) $tenant->id));
    }

    /**
     * Plan "All categories" (limit null / 0 set by the store's plan or an admin override):
     * the store sells every active top-level category, new ones included (StoreSellingCategories).
     * A store without a subscription and without an override keeps its approved list (#197).
     */
    public function includesAll(Tenant $tenant): bool
    {
        [$limit, $governs] = $this->limits->resolve(PlanLimit::Categories, (int) $tenant->id);

        return self::normalizeLimit($limit) === null && $governs;
    }

    /**
     * Vendor counter: used (approved), pending additions, projected total, limit and flags.
     *
     * @return array{all: bool, used: int, pending: int, projected: int, limit: int|null, remaining: int|null, at_limit: bool, over: bool}
     */
    public function status(Tenant $tenant): array
    {
        if ($this->includesAll($tenant)) {
            return ['all' => true, 'used' => 0, 'pending' => 0, 'projected' => 0, 'limit' => null, 'remaining' => null, 'at_limit' => false, 'over' => false];
        }

        $current = self::ids((array) $tenant->selling_category_ids);
        $projected = $this->projected($tenant);
        $limit = $this->limitFor($tenant);

        return [
            'all' => false,
            'used' => count($current),
            'pending' => count($projected) - count(array_intersect($projected, $current)),
            'projected' => count($projected),
            'limit' => $limit,
            'remaining' => $limit === null ? null : max(0, $limit - count($projected)),
            'at_limit' => $limit !== null && count($projected) >= $limit,
            'over' => $limit !== null && count($current) > $limit,
        ];
    }

    /**
     * Refuses a vendor change that adds categories beyond the limit (pending additions included).
     *
     * @param  list<int>  $requested
     *
     * @throws RequestRuleException
     */
    public function assertCanRequest(Tenant $tenant, array $requested): void
    {
        $pending = $this->changes->pendingFor((int) $tenant->id, TenantChangeType::Categories->value);
        $current = self::ids((array) $tenant->selling_category_ids);
        $target = $pending instanceof TenantChangeRequest
            ? array_values(array_unique([...self::ids($requested), ...array_diff(self::ids($pending->requested_ids), $current)]))
            : $requested;
        $this->guard($current, $target, $this->limitFor($tenant));
    }

    /**
     * Admin approval re-check against the store's quota at approval time.
     *
     * @throws RequestRuleException
     */
    public function assertCanApprove(Tenant $tenant, TenantChangeRequest $request): void
    {
        $reason = $this->approvalBlock($tenant, $request);

        if ($reason !== null) {
            throw new RequestRuleException($reason);
        }
    }

    /**
     * Reason the approve action is blocked, null when approving fits the quota.
     */
    public function approvalBlock(Tenant $tenant, TenantChangeRequest $request): ?string
    {
        $limit = $this->limitFor($tenant);

        if ($request->type !== TenantChangeType::Categories || self::allows((array) $tenant->selling_category_ids, $request->requested_ids, $limit)) {
            return null;
        }

        return (string) trans_choice('catalog::category_quota.approve_blocked', (int) $limit, ['count' => $limit, 'requested' => self::count($request->requested_ids)]);
    }

    /**
     * Approved categories plus the pending request's additions.
     *
     * @return list<int>
     */
    private function projected(Tenant $tenant): array
    {
        $current = self::ids((array) $tenant->selling_category_ids);
        $pending = $this->changes->pendingFor((int) $tenant->id, TenantChangeType::Categories->value);

        return $pending instanceof TenantChangeRequest
            ? array_values(array_unique([...$current, ...array_diff(self::ids($pending->requested_ids), $current)]))
            : $current;
    }

    /**
     * @param  array<int, mixed>  $current
     * @param  array<int, mixed>  $requested
     *
     * @throws RequestRuleException
     */
    private function guard(array $current, array $requested, ?int $limit): void
    {
        if (! self::allows($current, $requested, $limit)) {
            throw new RequestRuleException(self::message((int) $limit));
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_numeric')), static fn (int $id): bool => $id > 0)));
    }
}
