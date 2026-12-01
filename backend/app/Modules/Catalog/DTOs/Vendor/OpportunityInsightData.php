<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Modules\Catalog\Enums\CompetitionLevel;
use App\Modules\Catalog\Enums\OpportunityHeat;
use App\Modules\Catalog\Enums\OpportunityTrend;
use App\Shared\Money\Money;

/**
 * One Today's chances card (Figma 12:12050 opportunity card): tag chips (category · trend
 * · competition), "best markets" flags, the four stat tiles (score · est. profit ·
 * competition · product status), the price boxes (your cost · below market · suggested
 * price) and the "already added" state. Money is USD.
 */
final readonly class OpportunityInsightData
{
    /**
     * @param  array{low: int, high: int}|null  $belowMarket
     * @param  list<array{id: int, name: string, iso2: string, flag: string}>  $markets
     */
    public function __construct(
        public int $productId,
        public ?string $category,
        public float $marginPercent,
        public ?array $belowMarket,
        public Money $yourCost,
        public Money $suggestedPrice,
        public Money $estimatedProfit,
        public float $estimatedProfitPercent,
        public int $score,
        public int $recentOrders,
        public int $priorOrders,
        public int $categoryPeers,
        public OpportunityTrend $trend,
        public OpportunityHeat $heat,
        public CompetitionLevel $competition,
        public array $markets,
        public ?int $storeProductId,
    ) {}

    public function isAdded(): bool
    {
        return $this->storeProductId !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'category' => $this->category,
            'margin_percent' => $this->marginPercent,
            'below_market' => $this->belowMarket,
            'below_market_label' => $this->belowMarket === null ? null : (string) __('catalog::vendor.opportunities.insight.below_market_range', $this->belowMarket),
            'your_cost' => $this->yourCost->format(),
            'your_cost_minor' => $this->yourCost->minor,
            'suggested_price' => $this->suggestedPrice->format(),
            'estimated_profit' => $this->estimatedProfit->format(),
            'estimated_profit_percent' => $this->estimatedProfitPercent,
            'score' => $this->score,
            'recent_orders' => $this->recentOrders,
            'prior_orders' => $this->priorOrders,
            'category_peers' => $this->categoryPeers,
            'trend' => ['value' => $this->trend->value, 'label' => $this->trend->label(), 'tone' => $this->trend->tone()],
            'heat' => ['value' => $this->heat->value, 'label' => $this->heat->label()],
            'competition' => ['value' => $this->competition->value, 'label' => $this->competition->label(), 'tone' => $this->competition->tone()],
            'markets' => $this->markets,
            'added' => $this->isAdded(),
            'store_product_id' => $this->storeProductId,
        ];
    }
}
