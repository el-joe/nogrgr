<?php

namespace App\Modules\Catalog\DataTables\Vendor;

use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Catalog\Services\Vendor\StoreStockService;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\EloquentDataTable;

/**
 * Own products card grids: section "See all" pages (VEN-016a) and the inventory page
 * (VEN-016b, `view=inventory` renders the stock editor card).
 * Filters: search, status, section, stock (StockFilter), sort (StoreProductSort).
 * Columns: id, card (server-rendered card), meta (cards / table toggle, Figma 12:13462):
 *   {name, sku, image, price (formatted USD), stock (null = not tracked), min_stock,
 *    manage_stock, low_stock, is_active, is_featured, sold, variants, edit_url,
 *    active_url, stock_url}
 *
 * @extends BaseDataTable<StoreProduct>
 */
final class OwnProductsDataTable extends BaseDataTable
{
    /**
     * @var array<string, mixed>
     */
    private array $filters = [];

    private bool $inventory = false;

    public function __construct(
        private readonly OwnProductService $own,
        private readonly StoreProductPricingService $pricing,
        private readonly StoreStockService $stock,
        private readonly StoreCatalogReader $reader,
    ) {}

    public function forInventory(bool $inventory): self
    {
        $this->inventory = $inventory;

        return $this;
    }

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
        $query = $this->own->listing($this->filters)->with(['media', 'variants']);

        return isset($this->filters['section']) && ! isset($this->filters['sort']) ? $query : $this->stock->sorted($query, $this->filters);
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        return $table
            ->filter(static fn (): null => null)
            ->order(static fn (): null => null)
            ->addColumn('card', fn (StoreProduct $product): string => view($this->inventory ? 'catalog::vendor.own._inventory-card' : 'catalog::vendor.own._card', [
                'product' => $product,
                'price' => $this->pricing->ownPrice($product),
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

        return [
            'name' => $view->name,
            'sku' => $view->sku,
            'image' => $view->primaryImageUrl(),
            'price' => $this->pricing->ownPrice($product)->format(),
            'stock' => $product->stock,
            'min_stock' => $product->min_stock,
            'manage_stock' => $product->manage_stock,
            'low_stock' => $this->stock->isLow($product),
            'is_active' => $product->is_active,
            'is_featured' => $product->is_featured,
            'sold' => $product->sold_count,
            'variants' => $product->variants->count(),
            'edit_url' => vendor_route('catalog.own-products.edit', ['product' => $product->id]),
            'active_url' => vendor_route('catalog.own-products.active', ['product' => $product->id]),
            'stock_url' => vendor_route('catalog.own-products.stock', ['product' => $product->id]),
        ];
    }
}
