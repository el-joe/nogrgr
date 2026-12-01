<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\OpportunityInsightData;
use App\Modules\Catalog\Enums\CompetitionLevel;
use App\Modules\Catalog\Enums\OpportunityHeat;
use App\Modules\Catalog\Enums\OpportunityTrend;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Support\OpportunityScore;
use App\Modules\Commerce\Repositories\Contracts\OrderRepositoryContract;
use App\Modules\Localization\Models\Country;
use App\Shared\Services\BaseService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Today's chances (VEN-015, BA §3.2, Figma 12:12050): ranks the offered central products
 * by margin and builds each card's context in a few batched queries per page:
 *   velocity    the store's orders of the product, last 0–30 days vs 30–60 days (Commerce)
 *   saturation  other offered products in its primary category (Catalog, central)
 *   markets     the store's selling countries (max 9 flags); with the header country
 *               filter (`country`) that country leads the list
 *   prices      your cost = cost basis; suggested price / profit = store default markup
 *               through Commerce\Pricing (StoreProductPricingService::defaultUnit)
 * then derives trend, heat, competition and the score (Support\OpportunityScore).
 */
class OpportunityInsightService extends BaseService
{
    public const MARKETS = 9;

    public const WINDOW_DAYS = 30;

    /** @var array<int, int>|null central id => 1, memoised per request (Yajra builds rows one by one) */
    private ?array $imported = null;

    /** @var list<array{id: int, name: string, iso2: string, flag: string}>|null */
    private ?array $markets = null;

    /** Header "Select your country" filter, set by ranked() (null = every country). */
    private ?int $country = null;

    public function __construct(
        private readonly StoreCatalogService $catalog,
        private readonly StoreProductRepositoryContract $store,
        private readonly StoreProductPricingService $pricing,
        private readonly OrderRepositoryContract $orders,
    ) {}

    /**
     * Offered central products (page filters applied) ranked by margin, highest first.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function ranked(array $filters = []): Builder
    {
        $country = filter_var($filters['country'] ?? null, FILTER_VALIDATE_INT);
        $this->country = $country === false ? null : $country;
        $this->markets = null;

        return $this->store->rankByMargin($this->catalog->opportunities($filters))->with(['media', 'categories']);
    }

    /**
     * Card context for a page of products, keyed by central product id.
     *
     * @param  iterable<Product>  $products
     * @return array<int, OpportunityInsightData>
     */
    public function insights(iterable $products, ?CarbonImmutable $now = null): array
    {
        $products = collect($products)->values();
        $ids = $products->map(static fn (Product $product): int => (int) $product->id)->all();

        if ($ids === []) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $windows = $this->orders->centralProductOrderWindows($ids, $now->subDays(self::WINDOW_DAYS), $now->subDays(2 * self::WINDOW_DAYS));
        $peers = $this->store->categoryPeers(StoreCatalogService::tenantId(), $ids);
        $imported = $this->imported ??= array_flip($this->catalog->importedCentralIds());
        $focus = $this->country;
        $markets = $this->markets ??= $this->pricing->countriesFor(null)
            ->sortBy(static fn (Country $country): int => (int) $country->id === $focus ? 0 : 1)
            ->take(self::MARKETS)
            ->map(static fn (Country $country): array => ['id' => (int) $country->id, 'name' => (string) $country->name, 'iso2' => (string) $country->iso2, 'flag' => (string) $country->flag])
            ->values()
            ->all();
        $insights = [];

        foreach ($products as $product) {
            /** @var Product $product */
            $recent = $windows[$product->id]['recent'] ?? 0;
            $prior = $windows[$product->id]['prior'] ?? 0;
            $categoryPeers = $peers[$product->id] ?? 0;
            $margin = (float) ($product->marginPercentage() ?? 0.0);
            $heat = OpportunityHeat::of($recent);
            $competition = CompetitionLevel::of($categoryPeers);
            $unit = $this->pricing->defaultUnit($product);
            /** @var Category|null $category */
            $category = $product->relationLoaded('categories') ? $product->categories->sortBy('id')->first() : $product->categories()->orderBy('categories.id')->first();

            $insights[$product->id] = new OpportunityInsightData(
                productId: (int) $product->id,
                category: $category !== null ? (string) $category->name : null,
                marginPercent: $margin,
                belowMarket: OpportunityScore::belowMarket($margin),
                yourCost: $unit->cost,
                suggestedPrice: $unit->price,
                estimatedProfit: $unit->profitAmount,
                estimatedProfitPercent: OpportunityScore::profitPercent($unit->profitAmount->minor, $unit->price->minor),
                score: OpportunityScore::score($margin, $heat, $competition),
                recentOrders: $recent,
                priorOrders: $prior,
                categoryPeers: $categoryPeers,
                trend: OpportunityTrend::of($recent, $prior),
                heat: $heat,
                competition: $competition,
                markets: $markets,
                storeProductId: isset($imported[$product->id]) ? $this->catalog->storeProductFor((int) $product->id)?->id : null,
            );
        }

        return $insights;
    }
}
