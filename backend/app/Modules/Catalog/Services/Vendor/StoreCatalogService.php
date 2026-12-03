<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\MarketSelectionData;
use App\Modules\Catalog\DTOs\Vendor\StoreProductUpdateData;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Exceptions\StoreCatalogException;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductMarket;
use App\Modules\Catalog\Repositories\Contracts\ProductBadgeRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRejectionRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\CategoryService;
use App\Modules\Catalog\Services\ProductLabelService;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Vendor-side catalog of imported central products (VEN-010 … 015): import = add
 * store_products rows (idempotent, nothing copied, decision #65; this is also the
 * "approve" of the new products review, decision #181), active / featured
 * toggles, removal, sort, store business data (markups, category / badge placement),
 * opportunity markets. Central content changes only through approved edit requests.
 */
class StoreCatalogService extends BaseService
{
    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly StoreProductPricingService $pricing,
        private readonly CategoryService $categories,
        private readonly ProductBadgeRepositoryContract $badges,
        private readonly ProductLabelService $labels,
        private readonly StoreProductRejectionRepositoryContract $rejections,
    ) {}

    public static function tenantId(): int
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            throw new LogicException('The vendor catalog needs an initialized tenant.');
        }

        return (int) $tenant->getTenantKey();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    public function listing(array $filters = []): Builder
    {
        return $this->store->centralListing($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function newProducts(array $filters = []): Builder
    {
        return $this->store->newCentral(self::tenantId(), $filters);
    }

    /**
     * Today's chances (VEN-015): offered products ranked by sales then recency.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function opportunities(array $filters = []): Builder
    {
        $query = $this->store->offeredCentral(self::tenantId());
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $categoryId = filter_var($filters['category_id'] ?? null, FILTER_VALIDATE_INT);

        if ($search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static fn (Builder $inner) => $inner->where('products.name', 'like', $term)->orWhere('products.sku', 'like', $term));
        }

        if ($categoryId !== false && $categoryId !== null) {
            $query->whereHas('categories', static fn (Builder $categories) => $categories->where('categories.id', $categoryId));
        }

        if (($filters['added'] ?? null) === 'no') {
            $query->whereNotIn('products.id', $this->store->importedCentralIds());
        }

        // A product the store rejected under New products is not a chance any more (#181).
        $rejected = $this->rejections->centralIds();

        if ($rejected !== []) {
            $query->whereNotIn('products.id', $rejected);
        }

        // Today's chances country chip: every central product sells in every store country
        // (decision #115), so a selling country keeps all chances (their cards lead with it)
        // and any other country has none.
        $country = filter_var($filters['country'] ?? null, FILTER_VALIDATE_INT);

        if ($country !== false && $country !== null && ! array_key_exists($country, $this->sellingCountryOptions())) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function find(int $id): StoreProduct
    {
        return $this->store->findCentral($id) ?? throw (new ModelNotFoundException)->setModel(StoreProduct::class, [$id]);
    }

    public function offeredOrFail(int $centralProductId): Product
    {
        /** @var Product|null $product */
        $product = $this->store->offeredCentral(self::tenantId())->whereKey($centralProductId)->first();

        return $product ?? throw StoreCatalogException::notOffered();
    }

    /**
     * @return list<int>
     */
    public function importedCentralIds(): array
    {
        return $this->store->importedCentralIds();
    }

    public function storeProductFor(int $centralProductId): ?StoreProduct
    {
        return $this->store->findByCentralId($centralProductId);
    }

    /**
     * Imports central products into the store. Already imported products are skipped
     * (idempotent); products not offered to the store are refused.
     *
     * @param  list<int>|null  $centralIds  null = every new offered product
     * @return int number of products added
     */
    public function import(?array $centralIds): int
    {
        $tenantId = self::tenantId();
        // "Add all" = everything pending; explicit ids may also be older offered products the
        // store removed after its initial sync (they are not "new", decision #205).
        $query = $centralIds === null ? $this->store->newCentral($tenantId) : $this->store->undecidedCentral($tenantId);

        if ($centralIds !== null) {
            $centralIds = array_values(array_unique(array_map('intval', $centralIds)));
            $offered = $this->store->offeredCentral($tenantId)->whereIn('products.id', $centralIds)->count();

            if ($offered !== count($centralIds)) {
                throw StoreCatalogException::notOffered();
            }

            $query->whereIn('products.id', $centralIds);
        }

        $created = [];

        $this->transaction(function () use ($query, &$created): void {
            $sort = $this->store->nextSortOrder();

            $query->orderBy('products.id')->chunk(200, function ($products) use (&$created, &$sort): void {
                foreach ($products as $central) {
                    /** @var Product $central */
                    $created[] = $this->importOne($central, $sort++)->id;
                }
            });
        });

        if ($created === [] && $centralIds === null) {
            throw StoreCatalogException::nothingToImport();
        }

        if ($created !== []) {
            $this->dispatchAfterCommit(new StoreProductsChanged($tenantId, StoreProductChange::Imported, $created));
        }

        return count($created);
    }

    public function setActive(StoreProduct $product, bool $active): StoreProduct
    {
        $product->forceFill(['is_active' => $active])->save();
        event(new StoreProductsChanged(self::tenantId(), StoreProductChange::Updated, [$product->id]));

        return $product;
    }

    public function setFeatured(StoreProduct $product, bool $featured): StoreProduct
    {
        $product->forceFill(['is_featured' => $featured])->save();
        event(new StoreProductsChanged(self::tenantId(), StoreProductChange::Updated, [$product->id]));

        return $product;
    }

    /**
     * Removes the product from the store (it can be imported again later).
     */
    public function remove(StoreProduct $product): void
    {
        $ids = [$product->id];
        $central = $product->central_product_id !== null ? [$product->central_product_id] : [];
        $product->delete();
        event(new StoreProductsChanged(self::tenantId(), StoreProductChange::Removed, $ids, $central));
    }

    /**
     * @param  list<int>  $ids  every store product id, in display order
     */
    public function sort(array $ids): void
    {
        $known = $this->store->query()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (array_diff($ids, $known) !== [] || count($ids) !== count($known)) {
            throw StoreCatalogException::staleSort();
        }

        $this->store->saveSortOrder($ids);
        event(new StoreProductsChanged(self::tenantId(), StoreProductChange::Updated, $ids));
    }

    /**
     * @return EloquentCollection<int, StoreProduct>
     */
    public function sortable(): EloquentCollection
    {
        return $this->store->sortable();
    }

    /**
     * Saves the store business data of an imported product (VEN-012): markups per country /
     * variant, active / featured, store category and badge placement. Central content is
     * never written here (edit requests only).
     */
    public function update(StoreProduct $product, StoreProductUpdateData $data): StoreProduct
    {
        $this->transaction(function () use ($product, $data): void {
            $product->forceFill([
                'is_active' => $data->isActive,
                'is_featured' => $data->isFeatured,
                'category_ids' => $data->categoryIds === null ? null : $this->validCategoryIds($data->categoryIds),
                'badge_ids' => $data->badgeIds === null ? null : $this->validBadgeIds($data->badgeIds),
                ...($data->storeCategoryIds !== null ? ['store_category_ids' => $data->storeCategoryIds] : []),
                ...($data->shownLabelIds !== null ? ['hidden_label_ids' => $this->hiddenLabelIds($product, $data->shownLabelIds)] : []),
            ])->save();
            $this->pricing->saveRows($product, $data->pricing);
        }, $product->getConnectionName());

        $this->dispatchAfterCommit(new StoreProductsChanged(self::tenantId(), StoreProductChange::Updated, [$product->id]));

        return $product->refresh();
    }

    /**
     * Labels of a store product for the vendor edit page (decision #175): the platform's active
     * labels of the central product (preview text with sample placeholder values) and whether
     * the store shows each one. Labels are never created or edited by a store.
     *
     * @return list<array{id: int, icon: string|null, text: string, shown: bool}>
     */
    public function labelRows(StoreProductView $view): array
    {
        $hidden = array_flip($view->hiddenLabelIds());
        $labels = $this->labels;

        return array_map(static fn (ProductLabel $label): array => [
            'id' => $label->id,
            'icon' => $label->icon,
            'text' => $labels->render($label),
            'shown' => ! isset($hidden[$label->id]),
        ], $view->labels);
    }

    /**
     * The override row of the labels: the product's platform labels the store unticked
     * (null = none hidden, the product follows the platform).
     *
     * @param  list<int>  $shown
     * @return list<int>|null
     */
    private function hiddenLabelIds(StoreProduct $product, array $shown): ?array
    {
        $central = $product->isOwn() ? [] : array_map('intval', $product->centralProduct?->labels()->where('product_labels.is_active', true)->pluck('product_labels.id')->all() ?? []);
        $hidden = array_values(array_diff($central, $shown));

        return $hidden === [] ? null : $hidden;
    }

    /**
     * Select markets modal (VEN-015a): imports the opportunity when needed and stores its
     * markets with placements. Countries must be store selling countries.
     */
    public function saveMarkets(int $centralProductId, MarketSelectionData $data): StoreProduct
    {
        $central = $this->offeredOrFail($centralProductId);
        $allowed = $this->pricing->countriesFor($central)->pluck('id')->all();

        if ($data->markets === []) {
            throw StoreCatalogException::noMarkets();
        }

        if (array_diff(array_keys($data->markets), $allowed) !== []) {
            throw StoreCatalogException::marketNotSold();
        }

        $created = false;

        $product = $this->transaction(function () use ($central, $data, &$created): StoreProduct {
            $product = $this->store->findByCentralId($central->id);

            if ($product === null) {
                $product = $this->importOne($central, $this->store->nextSortOrder());
                $created = true;
            }

            $this->store->syncMarkets($product, $data->markets);

            return $product;
        });

        $this->dispatchAfterCommit(new StoreProductsChanged(self::tenantId(), $created ? StoreProductChange::Imported : StoreProductChange::Updated, [$product->id]));

        return $product;
    }

    /**
     * Markets of an imported product keyed by country id.
     *
     * @return Collection<int, StoreProductMarket>
     */
    public function markets(?StoreProduct $product): Collection
    {
        return $product === null ? collect() : $product->markets()->get()->keyBy('country_id');
    }

    /**
     * Countries the store may sell a central product in (select markets modal).
     *
     * @return Collection<int, Country>
     */
    public function marketCountries(Product $central): Collection
    {
        return $this->pricing->countriesFor($central);
    }

    /**
     * @return array{total: int, active: int, low_stock: int}
     */
    public function inventoryCounts(int $lowStockThreshold): array
    {
        return $this->store->inventoryCounts($lowStockThreshold);
    }

    /**
     * The store's selling countries id => name (Today's chances country chip).
     *
     * @return array<int, string>
     */
    public function sellingCountryOptions(): array
    {
        return $this->pricing->countriesFor(null)->mapWithKeys(static fn (Country $country): array => [(int) $country->id => (string) $country->name])->all();
    }

    /**
     * Category options (central taxonomy) id => path.
     *
     * @return array<int, string>
     */
    public function categoryOptions(): array
    {
        return $this->categories->parentOptions();
    }

    /**
     * @return array<int, string>
     */
    public function badgeOptions(): array
    {
        return $this->badges->allOrdered()
            ->filter(static fn (ProductBadge $badge): bool => $badge->is_active)
            ->mapWithKeys(static fn (ProductBadge $badge): array => [$badge->id => (string) $badge->name])
            ->all();
    }

    /**
     * Adds a central product to the store: one store_products row, nothing copied. An
     * earlier rejection of the product is cleared (approving wins, decision #181).
     */
    private function importOne(Product $central, int $sortOrder): StoreProduct
    {
        $this->rejections->restore([$central->id]);

        /** @var StoreProduct $product */
        $product = $this->store->create([
            'source' => StoreProductSource::Central,
            'central_product_id' => $central->id,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'imported_at' => now(),
        ]);

        return $product;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function validCategoryIds(array $ids): array
    {
        return array_values(array_intersect(array_map('intval', $ids), array_keys($this->categoryOptions())));
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function validBadgeIds(array $ids): array
    {
        return array_values(array_intersect(array_map('intval', $ids), array_keys($this->badgeOptions())));
    }
}
