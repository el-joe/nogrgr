<?php

use App\Modules\Billing\Enums\BillingTerm;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\SubscriptionService;
use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Str;

require_once __DIR__.'/CatalogHelpers.php';

/*
| Decision #201: the plan's PlanLimit::Categories quota after sign-up — vendor change
| requests (Vendor › Categories, Settings › General), pending additions, admin approval
| re-check, downgrade (kept, no additions) and the "All categories" plan access.
*/

beforeEach(function (): void {
    $this->cats = collect(range(1, 4))->map(fn (int $i): Category => Category::factory()->create(['name' => ['en' => "Cat {$i}", 'ar' => "تصنيف {$i}"]]));
    $this->tenant = $this->createTenant('quota-'.Str::lower(Str::random(6)), ['selling_category_ids' => [$this->cats[0]->id]]);
    $this->owner = $this->createVendorOwner($this->tenant, ['email' => 'quota-'.Str::lower(Str::random(6)).'@example.test']);
    $this->subscribe = function (?int $limit): Plan {
        $plan = Plan::factory()->create(['limits' => [PlanLimit::Categories->value => $limit]]);
        Subscription::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->delete();
        Subscription::factory()->create(['tenant_id' => $this->tenant->id, 'plan_id' => $plan->id]);

        return $plan;
    };
    $this->categoriesUrl = fn (string $path = ''): string => $this->tenantUrl($this->tenant, 'admin/catalog/categories'.$path);
    $this->generalUrl = fn (string $path = ''): string => $this->tenantUrl($this->tenant, 'admin/settings/general'.$path);
});

it('applies one counting rule: additions must fit, removals always pass, null / 0 = unlimited', function (): void {
    expect(StoreCategoryQuota::count([3, '3', 4, 0, -1, 'x']))->toBe(2)
        ->and(StoreCategoryQuota::normalizeLimit(0))->toBeNull()
        ->and(StoreCategoryQuota::normalizeLimit(null))->toBeNull()
        ->and(StoreCategoryQuota::allows([1], [1, 2], 2))->toBeTrue()
        ->and(StoreCategoryQuota::allows([1, 2], [1, 2, 3], 2))->toBeFalse()
        ->and(StoreCategoryQuota::allows([1, 2, 3], [1, 2], 1))->toBeTrue()
        ->and(StoreCategoryQuota::allows([1, 2, 3], [1, 2, 4], 2))->toBeFalse()
        ->and(StoreCategoryQuota::allows([1], [1, 2, 3], 0))->toBeTrue();
});

it('shows the counter and refuses a forced request beyond the plan limit on Vendor › Categories', function (): void {
    ($this->subscribe)(1);
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->get(($this->categoriesUrl)())
        ->assertOk()
        ->assertViewHas('categoryChange', fn (array $change): bool => $change['quota']['limit'] === 1 && $change['quota']['at_limit'])
        ->assertSee(__('catalog::category_quota.used', ['used' => 1, 'limit' => 1]))
        ->assertSee(StoreCategoryQuota::message(1))
        ->assertDontSee('id="category-change-modal"', false);

    $this->postJson(($this->categoriesUrl)('/change-request'), ['category_ids' => [$this->cats[1]->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category_ids' => StoreCategoryQuota::message(1)]);

    expect(TenantChangeRequest::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count())->toBe(0);
});

it('lets a request up to the limit through and counts it as pending', function (): void {
    ($this->subscribe)(2);
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->postJson(($this->categoriesUrl)('/change-request'), ['category_ids' => [$this->cats[1]->id]])->assertOk();

    $status = app(StoreCategoryQuota::class)->status($this->tenant->fresh());
    expect($status)->toMatchArray(['used' => 1, 'pending' => 1, 'projected' => 2, 'limit' => 2, 'at_limit' => true]);
});

it('allows removals on Settings › General but refuses additions at the limit', function (): void {
    $this->tenant->update(['selling_category_ids' => [$this->cats[0]->id, $this->cats[1]->id]]);
    ($this->subscribe)(2);
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->get(($this->generalUrl)())->assertOk()->assertSee(__('catalog::category_quota.add_disabled'));

    $this->postJson(($this->generalUrl)('/requests/categories'), ['add' => [$this->cats[2]->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['add' => StoreCategoryQuota::message(2)]);

    $this->postJson(($this->generalUrl)('/requests/categories'), ['remove' => [$this->cats[1]->id]])->assertOk();
});

it('keeps the categories of a store over its lowered limit and blocks additions', function (): void {
    $this->tenant->update(['selling_category_ids' => [$this->cats[0]->id, $this->cats[1]->id, $this->cats[2]->id]]);
    ($this->subscribe)(1);
    $tenant = $this->tenant->fresh();

    expect(app(StoreCategoryQuota::class)->status($tenant))->toMatchArray(['used' => 3, 'over' => true])
        ->and(StoreSellingCategories::approved($tenant))->toHaveCount(3);

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->categoriesUrl)())
        ->assertOk()
        ->assertSee(trans_choice('catalog::category_quota.over', 1, ['count' => 1, 'used' => 3]));
});

it('re-checks the plan when the admin approves and still lets the admin reject', function (): void {
    ($this->subscribe)(3);
    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->categoriesUrl)('/change-request'), ['category_ids' => [$this->cats[1]->id, $this->cats[2]->id]])
        ->assertOk();
    $change = TenantChangeRequest::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sole();
    ($this->subscribe)(2);

    $this->actingAs(catalogAdmin(['requests.tenant-changes.manage']), 'admin');
    $this->get($this->centralUrl("/admin/requests/tenant-changes/{$change->id}"))
        ->assertOk()
        ->assertSee('id="change-approval-block"', false);

    $this->postJson($this->centralUrl("/admin/requests/tenant-changes/{$change->id}/decision"), ['decision' => 'approve'])
        ->assertUnprocessable()
        ->assertJsonPath('message', trans_choice('catalog::category_quota.approve_blocked', 2, ['count' => 2, 'requested' => 3]));
    expect(Tenant::query()->find($this->tenant->id)->selling_category_ids)->toBe([$this->cats[0]->id]);

    $this->postJson($this->centralUrl("/admin/requests/tenant-changes/{$change->id}/decision"), ['decision' => 'reject', 'note' => 'Upgrade first'])->assertOk();
    expect($change->refresh()->status)->toBe(TenantChangeStatus::Rejected);
});

it('gives an "All categories" plan every active top-level category, new ones included', function (): void {
    ($this->subscribe)(null);
    $tenant = $this->tenant->fresh();
    $ids = $this->cats->pluck('id')->all();

    expect(StoreSellingCategories::approved($tenant))->toEqualCanonicalizing($ids)
        ->and(app(StoreCategoryQuota::class)->status($tenant)['all'])->toBeTrue();

    $new = Category::factory()->create();
    expect(StoreSellingCategories::approved($this->tenant->fresh()))->toContain($new->id);

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->categoriesUrl)())
        ->assertOk()
        ->assertSee(__('catalog::category_quota.all'));
});

it('keeps an unsubscribed store on its approved list (decision #197)', function (): void {
    expect(StoreSellingCategories::approved($this->tenant->fresh()))->toBe([$this->cats[0]->id]);
});

it('writes the full list when a store moves from "All categories" to a limited plan', function (): void {
    ($this->subscribe)(null);
    $limited = Plan::factory()->create(['limits' => [PlanLimit::Categories->value => 1]]);

    app(SubscriptionService::class)->subscribe($this->tenant->id, $limited, BillingTerm::Monthly, withTrial: false);

    $tenant = Tenant::query()->find($this->tenant->id);
    expect($tenant->selling_category_ids)->toEqualCanonicalizing($this->cats->pluck('id')->all())
        ->and(app(StoreCategoryQuota::class)->status($tenant))->toMatchArray(['all' => false, 'over' => true]);
});

it('saves the plan Category Access card: all = null, otherwise at least one parent category', function (): void {
    $this->actingAs(catalogAdmin(['plans.view', 'plans.manage']), 'admin');
    $payload = fn (array $overrides): array => array_replace_recursive([
        'name' => ['en' => 'Growth', 'ar' => 'النمو'],
        'status' => 'active',
        'monthly_price' => '59.00',
        'yearly_price' => '588.00',
        'trial_days' => 0,
        'limits' => ['products' => '100', 'categories' => '7'],
    ], $overrides);

    $this->postJson($this->centralUrl('/admin/plans'), $payload(['category_access_all' => '1']))->assertOk();
    expect(Plan::query()->latest('id')->first()->limit(PlanLimit::Categories))->toBeNull();

    $this->postJson($this->centralUrl('/admin/plans'), $payload(['category_access_all' => '0', 'limits' => ['categories' => '']]))
        ->assertUnprocessable()->assertJsonValidationErrors('limits.categories');

    $this->postJson($this->centralUrl('/admin/plans'), $payload(['category_access_all' => '0', 'limits' => ['categories' => '3']]))->assertOk();
    expect(Plan::query()->latest('id')->first()->limit(PlanLimit::Categories))->toBe(3);
});
