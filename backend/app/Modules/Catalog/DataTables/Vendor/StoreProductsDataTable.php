<?php

namespace App\Modules\Catalog\DataTables\Vendor;

use App\Modules\Catalog\DTOs\Vendor\StorePriceRow;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Catalog\Services\Vendor\StoreStockService;
use App\Modules\Catalog\Support\OpportunityScore;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\EloquentDataTable;

/**
 * Vendor › Products (VEN-010, Figma 12:12968): imported central products as a card grid.
 * Filters: search (central name / sku), status, category_id, stock (StockFilter),
 * image_ids (image search, ranked), sort (StoreProductSort; default = store sort).
 * Columns: id, card (server-rendered card), meta (strings HTML-escaped):
 *   {name, sku, image, door_price (cheapest "cost to your customer's door", formatted USD,
 *    Commerce\Pricing), door_country (iso2), margin_percent, below_market {low, high}|null
 *    (OpportunityScore band), stock, low_stock, is_active, is_featured, sold, edit_url,
 *    shipping_url, active_url, featured_url}
 *
 * @extends BaseDataTable<StoreProduct>
 */
final class StoreProductsDataTable extends BaseDataTable
{
    /**
     * @var array<string, mixed>
     */
    private array $filters = [];

    /**
     * @var array<int, StorePriceRow|null> per-row memo (card + meta share one pricing pass)
     */
    private array $cheapest = [];

    public function __construct(
        private readonly StoreCatalogService $catalog,
        private readonly StoreProductPricingService $pricing,
        private readonly StoreCatalogReader $reader,
        private readonly StoreStockService $stock,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function toJson(array $filters = []): JsonResponse
    {
        $this->filters = $this->stock->filters($filters);

        return parent::toJson($filters);
    }

    protected function query(): Builder
    {
        return $this->stock->sorted($this->reader->withRelations($this->catalog->listing($this->filters)), $this->filters);
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        return $table
            ->filter(static fn (): null => null)
            ->order(static fn (): null => null)
            ->addColumn('card', fn (StoreProduct $product): string => view('catalog::vendor.products._card', [
                'product' => $product,
                'view' => $this->reader->view($product),
                'cheapest' => $this->cheapest($product),
            ])->render())
            ->addColumn('meta', fn (StoreProduct $product): array => $this->meta($product))
            ->rawColumns(['card'])
            ->only(['id', 'card', 'meta']);
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(StoreProduct $product): array
    {
        $view = $this->reader->view($product);
        $cheapest = $this->cheapest($product);
        $margin = $cheapest?->marginPercent() ?? 0.0;

        return [
            'name' => $view->name,
            'sku' => $view->sku,
            'image' => $view->primaryImageUrl(),
            'door_price' => $cheapest?->price->format(),
            'door_country' => $cheapest?->iso2,
            'margin_percent' => $margin,
            'below_market' => OpportunityScore::belowMarket($margin),
            'stock' => $product->stock,
            'low_stock' => $this->stock->isLow($product),
            'is_active' => $product->is_active,
            'is_featured' => $product->is_featured,
            'sold' => $product->sold_count,
            'edit_url' => vendor_route('catalog.products.edit', ['product' => $product->id]),
            'shipping_url' => vendor_route('catalog.products.shipping', ['product' => $product->id]),
            'active_url' => vendor_route('catalog.products.active', ['product' => $product->id]),
            'featured_url' => vendor_route('catalog.products.featured', ['product' => $product->id]),
        ];
    }

    private function cheapest(StoreProduct $product): ?StorePriceRow
    {
        if (! array_key_exists($product->id, $this->cheapest)) {
            $this->cheapest[$product->id] = $this->pricing->cheapestRow($product);
        }

        return $this->cheapest[$product->id];
    }
}
