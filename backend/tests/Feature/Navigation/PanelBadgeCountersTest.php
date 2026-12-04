<?php

use App\Modules\Affiliates\Repositories\Contracts\AffiliateRepositoryContract;
use App\Modules\Affiliates\Repositories\Contracts\PayoutRequestRepositoryContract;
use App\Modules\Affiliates\Support\AffiliatesBadgeCounter;
use App\Modules\AfterSales\Repositories\Contracts\RefundRepositoryContract;
use App\Modules\AfterSales\Repositories\Contracts\ReturnRequestRepositoryContract;
use App\Modules\AfterSales\Support\ReturnsBadgeCounter;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Repositories\Contracts\TenantPayoutRepositoryContract;
use App\Modules\Billing\Support\BillingBadgeCounter;
use App\Modules\Commerce\Support\OrdersBadgeCounter;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Enums\DomainRequestStatus;
use App\Modules\Platform\Models\ComplianceProfile;
use App\Modules\Platform\Models\DomainRequest;
use App\Modules\Platform\Support\VendorsBadgeCounter;
use App\Modules\Reporting\Repositories\Contracts\OrderFactRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\CustomThemeRepositoryContract;
use App\Modules\Storefront\Support\ThemeReviewBadgeCounter;
use App\Shared\Navigation\NavigationBuilder;

/*
| Sidebar badge counters (admin): each key counts its real "needs someone to act" state
| and is left out for an admin without the item's view permission.
*/

require_once __DIR__.'/PanelBadgeHelpers.php';

it('counts paid orders awaiting processing and the to-ship queue per permission', function (): void {
    $this->mock(OrderFactRepositoryContract::class, function ($mock): void {
        $mock->shouldReceive('countAwaitingProcessing')->andReturn(4);
        $mock->shouldReceive('countToShip')->andReturn(7);
    });

    expect(app(OrdersBadgeCounter::class)->counts(badgeAdmin()))->toBe(['orders' => 4, 'shipping-queue' => 7])
        ->and(app(OrdersBadgeCounter::class)->counts(badgeAdmin(['orders.view'])))->toBe(['orders' => 4])
        ->and(app(OrdersBadgeCounter::class)->counts(badgeAdmin([])))->toBe([])
        ->and(app(OrdersBadgeCounter::class)->counts(null))->toBe([]);
});

it('counts open returns and refunds that need a person', function (): void {
    $this->mock(ReturnRequestRepositoryContract::class, fn ($mock) => $mock->shouldReceive('openCount')->andReturn(2));
    $this->mock(RefundRepositoryContract::class, fn ($mock) => $mock->shouldReceive('countNeedingAction')->withNoArgs()->andReturn(3));

    expect(app(ReturnsBadgeCounter::class)->counts(badgeAdmin()))->toBe(['returns' => 2, 'refunds' => 3])
        ->and(app(ReturnsBadgeCounter::class)->counts(badgeAdmin(['refunds.view'])))->toBe(['refunds' => 3]);
});

it('counts failed stores, pending sign-ups, KYC to review and pending domains', function (): void {
    badgeTenant(['status' => 'failed']);
    badgeTenant(['status' => 'active']);
    $kyc = badgeTenant();
    ComplianceProfile::factory()->create(['tenant_id' => $kyc->id, 'status' => ComplianceStatus::NeedsReview]);
    $verified = badgeTenant();
    ComplianceProfile::factory()->create(['tenant_id' => $verified->id, 'status' => ComplianceStatus::Verified]);
    DomainRequest::factory()->create(['tenant_id' => $kyc->id, 'status' => DomainRequestStatus::Pending]);

    $counts = app(VendorsBadgeCounter::class)->counts(badgeAdmin());

    expect($counts['vendors.index'])->toBe(1)
        ->and($counts['vendors.compliance'])->toBe(1)
        ->and($counts['vendors.domains'])->toBe(1)
        ->and($counts)->toHaveKey('vendors.pending')
        ->and(app(VendorsBadgeCounter::class)->counts(badgeAdmin(['vendors.kyc.view'])))->toBe(['vendors.compliance' => 1]);
});

it('counts past-due subscriptions and open payouts', function (): void {
    $plan = Plan::factory()->create();
    Subscription::factory()->status(SubscriptionStatus::PastDue)->create(['tenant_id' => badgeTenant()->id, 'plan_id' => $plan->id]);
    Subscription::factory()->create(['tenant_id' => badgeTenant()->id, 'plan_id' => $plan->id]);
    $this->mock(TenantPayoutRepositoryContract::class, fn ($mock) => $mock->shouldReceive('countOpen')->andReturn(5));

    expect(app(BillingBadgeCounter::class)->counts(badgeAdmin()))->toBe(['subscriptions' => 1, 'finance.payouts' => 5])
        ->and(app(BillingBadgeCounter::class)->counts(badgeAdmin(['finance.payouts.view'])))->toBe(['finance.payouts' => 5]);
});

it('counts pending partner sign-ups and payout requests, and themes to review', function (): void {
    $this->mock(AffiliateRepositoryContract::class, fn ($mock) => $mock->shouldReceive('countPending')->andReturn(1));
    $this->mock(PayoutRequestRepositoryContract::class, fn ($mock) => $mock->shouldReceive('countPending')->andReturn(2));
    $this->mock(CustomThemeRepositoryContract::class, fn ($mock) => $mock->shouldReceive('countPendingReview')->andReturn(3));

    expect(app(AffiliatesBadgeCounter::class)->counts(badgeAdmin()))->toBe(['affiliates.accounts' => 1, 'affiliates.payouts' => 2])
        ->and(app(AffiliatesBadgeCounter::class)->counts(badgeAdmin(['affiliates.view'])))->toBe(['affiliates.accounts' => 1])
        ->and(app(ThemeReviewBadgeCounter::class)->counts(badgeAdmin()))->toBe(['storefront.theme-review' => 3])
        ->and(app(ThemeReviewBadgeCounter::class)->counts(badgeAdmin([])))->toBe([]);
});

it('rolls children badge keys up to a group without its own key', function (): void {
    $config = [[
        'key' => 'main',
        'label' => null,
        'items' => [
            ['key' => 'vendors', 'label' => 'navigation.admin.vendors', 'children' => [
                ['key' => 'a', 'label' => 'a', 'route' => 'admin.dashboard', 'badge' => 'vendors.pending'],
                ['key' => 'b', 'label' => 'b', 'route' => 'admin.dashboard', 'badge' => 'vendors.domains'],
                ['key' => 'c', 'label' => 'c', 'route' => 'admin.dashboard'],
            ]],
            ['key' => 'requests', 'label' => 'navigation.admin.requests_center', 'badge' => 'requests', 'children' => [
                ['key' => 'd', 'label' => 'd', 'route' => 'admin.dashboard', 'badge' => 'requests.products'],
            ]],
        ],
    ]];

    $items = app(NavigationBuilder::class)->build($config, null)[0]['items'];

    expect($items[0]['badges'])->toBe(['vendors.pending', 'vendors.domains'])
        ->and($items[0]['children'][2]['badges'])->toBe([])
        ->and($items[1]['badges'])->toBe(['requests']);
});
