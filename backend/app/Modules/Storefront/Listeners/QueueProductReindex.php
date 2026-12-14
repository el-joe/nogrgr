<?php

namespace App\Modules\Storefront\Listeners;

use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Events\BadgesChanged;
use App\Modules\Catalog\Events\LabelsChanged;
use App\Modules\Catalog\Events\ProductUpdated;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Enums\PromotionKind;
use App\Modules\Commerce\Events\OrderCancelled;
use App\Modules\Commerce\Events\OrderPaid;
use App\Modules\Commerce\Events\OrderPlaced;
use App\Modules\Commerce\Events\PromotionsChanged;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\StoreFlashSale;
use App\Modules\Commerce\Models\StoreFlashSaleProduct;
use App\Modules\Engagement\Events\ReviewModerated;
use App\Modules\Engagement\Events\ReviewSubmitted;
use App\Modules\Inventory\Events\StockChanged;
use App\Modules\Inventory\Events\StoreStockChanged;
use App\Modules\Storefront\Jobs\FanOutProductReindex;
use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Modules\Storefront\Support\ProductIndexQueue;

/**
 * Domain events → reindex of only the store products they touch (decision #224). Store
 * events reindex their products after the request; central events (a product, its stock,
 * a platform flash sale) fan out to the stores selling them; store-wide changes (badges,
 * labels) queue every product of the store in chunks. The store taxonomy snapshot is still
 * versioned by ProductIndex::bump().
 */
class QueueProductReindex
{
    public function storeProducts(StoreProductsChanged $event): void
    {
        ProductIndex::bump($event->tenantId);
        ProductIndexQueue::touch($event->tenantId, $event->productIds);
    }

    public function centralProduct(ProductUpdated|StockChanged $event): void
    {
        if ($event instanceof ProductUpdated) {
            ProductIndex::bump();
        }

        FanOutProductReindex::dispatch(null, false, [$event->productId])->delay(now()->addSeconds(3));
    }

    public function storeStock(StoreStockChanged $event): void
    {
        ProductIndexQueue::touch($event->tenantId, [$event->storeProductId]);
    }

    public function order(OrderPlaced|OrderPaid|OrderCancelled $event): void
    {
        ProductIndexQueue::touch($event->tenantId, $event->order->loadMissing('items')->items->pluck('store_product_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }

    public function review(ReviewSubmitted|ReviewModerated $event): void
    {
        if (tenancy()->initialized) {
            ProductIndexQueue::touch((int) tenant()?->getTenantKey(), [(int) $event->review->store_product_id]);
        }
    }

    public function badgesOrLabels(BadgesChanged|LabelsChanged $event): void
    {
        ProductIndex::bump($event->tenantId);

        // A store's own placement change already queued its products (StoreProduct saved); a platform list
        // edit that names its products reindexes only those in the stores selling them; the rest every card.
        if ($event instanceof BadgesChanged && $event->tenantId === null && $event->centralProductIds !== null) {
            if ($event->centralProductIds === []) {
                return; // settings only (name / active): read live, the bump above is enough
            }

            FanOutProductReindex::dispatch(null, false, $event->centralProductIds)->delay(now()->addSeconds(3));
        } elseif ($event->tenantId === null || $event instanceof LabelsChanged) {
            ProductIndexQueue::store($event->tenantId);
        }
    }

    public function promotions(PromotionsChanged $event): void
    {
        ProductIndex::bump($event->tenantId);

        if ($event->kind !== PromotionKind::FlashSale) {
            return;
        }

        $key = $event->source->value.':'.$event->promotionId;

        if ($event->source === DiscountSource::Central) {
            $central = FlashSale::query()->with('products:id')->find($event->promotionId)?->products->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all() ?? [];
            FanOutProductReindex::dispatch($event->tenantId === null ? null : [$event->tenantId], false, $central, $key)->delay(now()->addSeconds(3));

            return;
        }

        if ($event->tenantId === null) {
            return;
        }

        // A store sale: its own products here, its central products and the products it priced through the fan-out.
        $rows = tenancy()->initialized ? (StoreFlashSale::query()->with('productRows')->find($event->promotionId)->productRows ?? collect()) : collect();
        $own = $rows->filter(static fn (StoreFlashSaleProduct $row): bool => $row->product_source === StoreProductSource::Own)->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $central = $rows->filter(static fn (StoreFlashSaleProduct $row): bool => $row->product_source === StoreProductSource::Central)->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all();

        ProductIndexQueue::touch($event->tenantId, $own);
        FanOutProductReindex::dispatch([$event->tenantId], false, $central, $key)->delay(now()->addSeconds(3));
    }
}
