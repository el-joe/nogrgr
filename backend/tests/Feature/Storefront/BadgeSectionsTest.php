<?php

use App\Modules\Catalog\DTOs\BadgeAssignmentData;
use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Modules\Catalog\Models\ProductTrendingScore;
use App\Modules\Catalog\Services\BadgeService;
use App\Modules\Catalog\Services\TrendingRankingService;
use App\Modules\Reporting\Models\ProductDailyFact;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Services\StoreThemeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Commerce/FulfilmentHelpers.php';

/*
| Decision #173: badge lists per shopping country, the product's real badge on the product
| page, and the precomputed Trending-now sales-velocity ranking.
*/

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('central');
    $this->seed(ThemeCatalogSeeder::class);
    $this->shop = shopSetup();
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-1'));
    tenancy()->end();
    $this->badges = app(BadgeService::class);
    $this->get_ = function (string $path) {
        app()->forgetScopedInstances();

        return $this->withSession(['storefront.country_id' => $this->shop->sa->id])->get($this->tenantUrl($this->shop->tenant, $path))->assertOk();
    };
});

it('shows the product badge on the product page', function (): void {
    $this->badges->assign($this->badges->badge(BadgeType::Featured), new BadgeAssignmentData([$this->shop->central->id]));

    ($this->get_)('/products/'.$this->shop->catalog->id)->assertSee('class="epd-badge" data-badge="featured"', false);
});

it('uses the country list of a badge instead of its default list in that country', function (): void {
    $badge = $this->badges->badge(BadgeType::Featured);
    $this->badges->assign($badge, new BadgeAssignmentData([$this->shop->central->id]));
    ($this->get_)('/')->assertSee('data-badge="featured"', false);

    // A list for the shopping country that does not hold the product replaces the default one there.
    $other = Product::factory()->create();
    ProductBadgeAssignment::query()->create(['product_badge_id' => $badge->id, 'product_id' => $other->id, 'country_id' => $this->shop->sa->id, 'sort_order' => 0]);
    // Written without the badge service (no event): reindex the product as the service would.
    $this->shop->tenant->run(fn () => app(ProductIndexer::class)->reindex([$this->shop->catalog->id]));
    tenancy()->end();

    ($this->get_)('/')->assertDontSee('data-badge="featured"', false);
});

it('ranks trending products by decayed sales velocity', function (): void {
    $now = CarbonImmutable::parse('2026-12-02 12:00:00');
    $tenantId = (int) $this->shop->tenant->getTenantKey();

    foreach ([[11, '2026-12-02', 2], [12, '2026-11-30', 10], [13, '2026-11-20', 500]] as [$product, $day, $units]) {
        ProductDailyFact::query()->withoutGlobalScopes()->create(['tenant_id' => $tenantId, 'store_product_id' => $product, 'day' => $day, 'units' => $units]);
    }

    expect(app(TrendingRankingService::class)->refresh($now))->toBe(2)
        // 2 units today (2 / 1) outrank 10 units two days ago (10 / 49); the old sale is outside the window.
        ->and(app(TrendingRankingService::class)->top($tenantId, 10))->toBe([11, 12])
        ->and(ProductTrendingScore::query()->count())->toBe(2);
});

it('weighs a sale by its age', function (): void {
    expect(TrendingRankingService::weigh(10, 0))->toBe(10.0)
        ->and(TrendingRankingService::weigh(10, 24))->toBe(0.4);
});
