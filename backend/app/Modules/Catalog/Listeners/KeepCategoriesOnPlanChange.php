<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Events\SubscriptionPlanChanging;
use App\Modules\Billing\Services\EffectivePlanLimits;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryContract;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\TenantRepositoryContract;

/**
 * Decision #201: a store moving from an "All categories" plan to a limited one keeps every
 * category it sold — the derived "all" list is written to selling_category_ids (never
 * removed); it simply cannot add more until it is under the new limit. Moving to an "all"
 * plan needs nothing: StoreSellingCategories derives the full list from the plan.
 */
final class KeepCategoriesOnPlanChange
{
    public function __construct(
        private readonly EffectivePlanLimits $limits,
        private readonly CategoryRepositoryContract $categories,
        private readonly TenantRepositoryContract $tenants,
    ) {}

    public function handle(SubscriptionPlanChanging $event): void
    {
        $previous = StoreCategoryQuota::normalizeLimit($this->limits->forPlan(PlanLimit::Categories, $event->tenantId, $event->previousPlan));
        $next = StoreCategoryQuota::normalizeLimit($this->limits->forPlan(PlanLimit::Categories, $event->tenantId, $event->newPlan));
        $wasAll = $previous === null && $this->limits->governs(PlanLimit::Categories, $event->tenantId);

        if (! $wasAll || $next === null) {
            return;
        }

        $tenant = $this->tenants->find($event->tenantId);

        if (! $tenant instanceof Tenant) {
            return;
        }

        $all = $this->categories->activeTopLevel()->map(static fn (Category $category): int => (int) $category->id)->all();
        $ids = array_values(array_unique([...StoreSellingCategories::stored($tenant), ...$all]));
        sort($ids);
        $this->tenants->update($tenant, ['selling_category_ids' => $ids === [] ? null : $ids]);
    }
}
