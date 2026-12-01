<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\InventoryUpdateData;
use App\Modules\Catalog\Enums\StockFilter;
use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Enums\StoreProductSort;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Inventory\Services\Alerts\StockAlertService;
use App\Shared\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock side of the vendor product lists (VEN-010 / 016 / 016b, Figma 12:12968, 12:17880):
 * list filters + sort, KPI counts and the inventory row edit (min stock, manage stock).
 * Low stock = manage_stock on, stock above 0 and ≤ min_stock, else ≤ the store setting
 * "low_stock_threshold" (Settings › Notifications) — the StockAlertService rule.
 */
class StoreStockService extends BaseService
{
    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly StockAlertService $alerts,
        private readonly OwnProductService $own,
    ) {}

    public function threshold(): int
    {
        return $this->alerts->storeThreshold();
    }

    /**
     * The list filters plus the store threshold the low-stock filter needs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function filters(array $filters): array
    {
        return $filters + ['low_stock_threshold' => $this->threshold()];
    }

    /**
     * Applies ?sort= (StoreProductSort) or the image search ranking (image_ids, best first).
     *
     * @param  Builder<StoreProduct>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    public function sorted(Builder $query, array $filters): Builder
    {
        $ranked = isset($filters['image_ids']) && is_array($filters['image_ids']) ? array_values(array_map('intval', $filters['image_ids'])) : [];

        return $this->store->applySort($query, StoreProductSort::tryFrom((string) ($filters['sort'] ?? '')) ?? StoreProductSort::Manual, $ranked);
    }

    /**
     * @return array{total: int, active: int, featured: int, low_stock: int, out_of_stock: int}
     */
    public function counts(StoreProductSource $source): array
    {
        return $this->store->stockCounts($this->threshold(), $source);
    }

    /**
     * Select options of the list toolbars.
     *
     * @return array{stock: array<string, string>, sort: array<string, string>}
     */
    public function options(): array
    {
        return ['stock' => StockFilter::options(), 'sort' => StoreProductSort::options()];
    }

    public function isLow(StoreProduct $product): bool
    {
        if (! $product->manage_stock || $product->stock === null || $product->stock <= 0) {
            return false;
        }

        return $product->stock <= ($product->min_stock > 0 ? $product->min_stock : $this->threshold());
    }

    /**
     * Inventory row edit (VEN-016b): stock (through OwnProductService so alerts fire), the
     * low-stock minimum and the manage-stock switch. A product that stops tracking stock
     * keeps its last count but is never low / out of stock for the storefront rules.
     */
    public function updateInventory(StoreProduct $product, InventoryUpdateData $data): StoreProduct
    {
        $this->transaction(function () use ($product, $data): void {
            $changes = array_filter([
                'min_stock' => $data->minStock,
                'manage_stock' => $data->manageStock,
            ], static fn (mixed $value): bool => $value !== null);

            if ($changes !== []) {
                $product->forceFill($changes)->save();
            }
        });

        if ($data->stock !== null || $data->variantStock !== []) {
            return $this->own->updateStock($product, $data->stock, $data->variantStock);
        }

        event(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Updated, [$product->id]));

        return $product->refresh();
    }
}
