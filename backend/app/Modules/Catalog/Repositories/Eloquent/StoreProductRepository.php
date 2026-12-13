<?php

namespace App\Modules\Catalog\Repositories\Eloquent;

use App\Modules\Catalog\Enums\AssignmentScope;
use App\Modules\Catalog\Enums\OwnProductSection;
use App\Modules\Catalog\Enums\StockFilter;
use App\Modules\Catalog\Enums\StoreProductFilter;
use App\Modules\Catalog\Enums\StoreProductSort;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductMarket;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRejectionRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Support\CatalogSearch;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * @extends BaseRepository<StoreProduct>
 */
class StoreProductRepository extends BaseRepository implements StoreProductRepositoryContract
{
    public function __construct(
        private readonly StoreSellingCategories $sellingCategories,
        private readonly StoreProductRejectionRepositoryContract $rejections,
    ) {}

    protected function model(): string
    {
        return StoreProduct::class;
    }

    public function centralListing(array $filters = []): Builder
    {
        $query = $this->query()->central();
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $categoryId = filter_var($filters['category_id'] ?? null, FILTER_VALIDATE_INT);

        if ($search !== '') {
            $query->whereIn('central_product_id', $this->centralIdsMatching($search));
        }

        if ($categoryId !== false && $categoryId !== null) {
            $centralIds = Product::query()->whereHas('categories', static fn (Builder $categories) => $categories->where('categories.id', $categoryId))->pluck('products.id')->all();
            $query->where(static function (Builder $inner) use ($categoryId, $centralIds): void {
                $inner->whereJsonContains('category_ids', (int) $categoryId)
                    ->orWhere(static fn (Builder $central) => $central->whereNull('category_ids')->whereIn('central_product_id', $centralIds));
            });
        }

        return $this->applyStatus($query, $filters);
    }

    public function ownListing(array $filters = []): Builder
    {
        $query = $this->query()->own();
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';

        if ($search !== '') {
            CatalogSearch::nameOrSku($query, $search);
        }

        $section = OwnProductSection::tryFrom((string) ($filters['section'] ?? ''));

        if ($section !== null) {
            $this->applySection($query, $section);
        }

        return $this->applyStatus($query, $filters);
    }

    public function ownSection(OwnProductSection $section, int $limit): Collection
    {
        return $this->applySection($this->query()->own()->with('media'), $section)->limit($limit)->get();
    }

    public function findCentral(int $id): ?StoreProduct
    {
        return $this->query()->central()->find($id);
    }

    public function findOwn(int $id): ?StoreProduct
    {
        return $this->query()->own()->find($id);
    }

    public function findByCentralId(int $centralProductId): ?StoreProduct
    {
        return $this->query()->where('central_product_id', $centralProductId)->first();
    }

    public function importedCentralIds(): array
    {
        return $this->query()->central()->pluck('central_product_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    public function offeredCentral(int $tenantId): Builder
    {
        $query = Product::query()->published();
        $categoryIds = $this->sellingCategories->expandedFor($this->tenantFor($tenantId));

        // Explicitly assigned products stay offered whatever their category; products open
        // to every store only inside the store's approved categories — a store without
        // approved categories gets nothing by category (decisions #181 b, #197).
        $assigned = static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('product_tenant_assignments')
            ->whereColumn('product_tenant_assignments.product_id', 'products.id')
            ->where('product_tenant_assignments.tenant_id', $tenantId);

        if ($categoryIds === []) {
            return $query->whereExists($assigned);
        }

        $inCategories = static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('category_product')
            ->whereColumn('category_product.product_id', 'products.id')
            ->whereIn('category_product.category_id', $categoryIds);

        return $query->where(static fn (Builder $offered) => $offered
            ->whereExists($assigned)
            ->orWhere(static fn (Builder $open) => $open->where('products.assignment_scope', AssignmentScope::All)->whereExists($inCategories)));
    }

    public function rankByMargin(Builder $query): Builder
    {
        $basis = 'CASE WHEN products.sale_price > 0 THEN products.sale_price ELSE products.base_price END';

        return $query
            ->whereNotNull('products.cost_price')
            ->whereRaw("products.cost_price < {$basis}")
            ->orderByRaw("({$basis} - products.cost_price) * 1.0 / ({$basis}) DESC")
            ->orderByDesc('products.sold_count')
            ->orderByDesc('products.id');
    }

    public function inventoryCounts(int $threshold): array
    {
        $row = StoreProduct::query()->toBase()
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END), 0) AS active,'
                .' COALESCE(SUM(CASE WHEN source = ? AND manage_stock = ? AND stock IS NOT NULL'
                .' AND stock <= (CASE WHEN min_stock > 0 THEN min_stock ELSE ? END) THEN 1 ELSE 0 END), 0) AS low_stock',
                [true, StoreProductSource::Own->value, true, $threshold])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'active' => (int) ($row->active ?? 0), 'low_stock' => (int) ($row->low_stock ?? 0)];
    }

    public function categoryPeers(int $tenantId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $connection = Product::query()->getConnection();
        $primary = $connection->table('category_product')
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->selectRaw('product_id, MIN(category_id) AS category_id')
            ->pluck('category_id', 'product_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $counts = $primary === [] ? [] : $connection->table('category_product')
            ->whereIn('category_id', array_values(array_unique($primary)))
            ->whereIn('product_id', $this->offeredCentral($tenantId)->select('products.id'))
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(DISTINCT product_id) AS total')
            ->pluck('total', 'category_id')
            ->map(static fn ($total): int => (int) $total)
            ->all();
        $peers = [];

        foreach ($productIds as $id) {
            $category = $primary[$id] ?? null;
            $peers[$id] = $category === null ? 0 : max(0, ($counts[$category] ?? 1) - 1);
        }

        return $peers;
    }

    public function newCentral(int $tenantId, array $filters = []): Builder
    {
        $query = $this->undecidedCentral($tenantId);
        $tenant = $this->tenantFor($tenantId);

        if ($tenant?->catalog_synced_at !== null) {
            $query->whereNot(fn (Builder $before) => $this->beforeCutoff($before, $tenant));
        }

        return $this->applyCentralFilters($query, $filters);
    }

    public function undecidedCentral(int $tenantId): Builder
    {
        return $this->excludeDecided($this->offeredCentral($tenantId));
    }

    public function initialSyncCentral(Tenant $tenant): Builder
    {
        $query = $this->undecidedCentral((int) $tenant->getTenantKey());

        return $tenant->catalog_synced_at === null
            ? $query
            : $query->where(fn (Builder $before) => $this->beforeCutoff($before, $tenant));
    }

    public function gainedCategoriesCentral(int $tenantId, array $categoryIds, bool $withDescendants = true): Builder
    {
        $categoryIds = $withDescendants ? $this->sellingCategories->expandIds($categoryIds) : array_values(array_filter($categoryIds, static fn (int $id): bool => $id > 0));

        return $this->undecidedCentral($tenantId)
            ->where('products.assignment_scope', AssignmentScope::All)
            ->whereExists(static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('category_product')
                ->whereColumn('category_product.product_id', 'products.id')
                ->whereIn('category_product.category_id', $categoryIds === [] ? [0] : $categoryIds));
    }

    public function categoriesMissingFromStore(int $tenantId): array
    {
        $selling = $this->sellingCategories->expandedFor($this->tenantFor($tenantId));

        if ($selling === []) {
            return [];
        }

        $connection = Product::query()->getConnection();
        $offered = $connection->table('category_product')
            ->whereIn('category_id', $selling)
            ->whereIn('product_id', $this->undecidedCentral($tenantId)->where('products.assignment_scope', AssignmentScope::All)->select('products.id'))
            ->distinct()->pluck('category_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $inStore = $this->importedCentralIds();

        if ($offered === [] || $inStore === []) {
            return $offered;
        }

        // shortcut: one whereIn over the store's central ids, chunk it if stores pass ~50k products.
        $held = $connection->table('category_product')
            ->whereIn('category_id', $offered)
            ->whereIn('product_id', $inStore)
            ->distinct()->pluck('category_id')->map(static fn (mixed $id): int => (int) $id)->all();

        return array_values(array_diff($offered, $held));
    }

    public function lostCategoriesCentralIds(int $tenantId, array $categoryIds): array
    {
        $categoryIds = $this->sellingCategories->expandIds($categoryIds);
        $inStore = $this->importedCentralIds();

        if ($categoryIds === [] || $inStore === []) {
            return [];
        }

        // shortcut: one whereIn over the store's central ids, chunk it if stores pass ~50k products.
        $inLost = Product::query()->whereIn('products.id', $inStore)
            ->whereExists(static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('category_product')
                ->whereColumn('category_product.product_id', 'products.id')
                ->whereIn('category_product.category_id', $categoryIds))
            ->pluck('products.id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($inLost === []) {
            return [];
        }

        $kept = $this->offeredCentral($tenantId)->whereIn('products.id', $inLost)->pluck('products.id')->map(static fn (mixed $id): int => (int) $id)->all();

        return array_values(array_diff($inLost, $kept));
    }

    public function insertCentralSelections(array $centralIds, int $firstSortOrder): array
    {
        $centralIds = array_values(array_unique(array_map('intval', $centralIds)));

        if ($centralIds === []) {
            return [];
        }

        $now = now();
        $rows = [];

        foreach ($centralIds as $offset => $centralId) {
            $rows[] = [
                'source' => StoreProductSource::Central->value,
                'central_product_id' => $centralId,
                'is_active' => true,
                'sort_order' => $firstSortOrder + $offset,
                'imported_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // The unique central_product_id index makes a concurrent or repeated insert a no-op.
        $this->query()->toBase()->insertOrIgnore($rows);

        return $this->query()->where('imported_at', $now)->whereIn('central_product_id', $centralIds)
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Products that were already in the platform catalog for the store at its cut-off
     * (decision #205): published up to `catalog_synced_at` (a missing publish date counts as
     * old) and, at that moment, either assigned to the store or open to every store in one
     * of the categories it was approved for (`catalog_sync_category_ids` with sub-categories).
     * They joined the store at the initial sync; only the rest of the offer is "new".
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function beforeCutoff(Builder $query, Tenant $tenant): Builder
    {
        $cutoff = $tenant->catalog_synced_at;
        $tenantId = (int) $tenant->getTenantKey();
        $snapshot = $this->sellingCategories->expandIds(array_map('intval', (array) ($tenant->catalog_sync_category_ids ?? [])));

        return $query
            ->where(static fn (Builder $published) => $published->whereNull('products.published_at')->orWhere('products.published_at', '<=', $cutoff))
            ->where(static function (Builder $known) use ($cutoff, $tenantId, $snapshot): void {
                $known->whereExists(static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('product_tenant_assignments')
                    ->whereColumn('product_tenant_assignments.product_id', 'products.id')
                    ->where('product_tenant_assignments.tenant_id', $tenantId)
                    ->where(static fn (QueryBuilder $at) => $at->whereNull('product_tenant_assignments.created_at')->orWhere('product_tenant_assignments.created_at', '<=', $cutoff)));

                if ($snapshot !== []) {
                    $known->orWhere(static fn (Builder $open) => $open->where('products.assignment_scope', AssignmentScope::All)
                        ->whereExists(static fn (QueryBuilder $exists) => $exists->selectRaw('1')->from('category_product')
                            ->whereColumn('category_product.product_id', 'products.id')
                            ->whereIn('category_product.category_id', $snapshot)));
                }
            });
    }

    private function tenantFor(int $tenantId): ?Tenant
    {
        $current = tenant();

        if ($current instanceof Tenant && (int) $current->getTenantKey() === $tenantId) {
            return $current;
        }

        $tenant = Tenant::query()->find($tenantId);

        return $tenant instanceof Tenant ? $tenant : null;
    }

    public function rejectedCentral(array $filters = []): Builder
    {
        $ids = $this->rejections->centralIds();

        return $this->applyCentralFilters(Product::query()->published()->whereIn('products.id', $ids === [] ? [0] : $ids), $filters);
    }

    /**
     * Leaves out the central products the store already decided on: approved
     * (`store_products`) or rejected (`store_product_rejections`). When the tenant database
     * sits on the same MySQL server as the central one, this is an anti-join on the two
     * unique indexes inside the one central query; otherwise (other server, SQLite) the
     * decided ids are read from the tenant database and bound as a list.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function excludeDecided(Builder $query): Builder
    {
        $database = $this->tenantDatabaseOnCentralServer($query);

        if ($database === null) {
            $decided = [...$this->importedCentralIds(), ...$this->rejections->centralIds()];

            return $decided === [] ? $query : $query->whereNotIn('products.id', $decided);
        }

        foreach (['store_products', 'store_product_rejections'] as $table) {
            $query->whereNotExists(static fn (QueryBuilder $exists) => $exists->selectRaw('1')
                ->from($database.'.'.$table)
                ->whereColumn($database.'.'.$table.'.central_product_id', 'products.id'));
        }

        return $query;
    }

    /**
     * Name of the tenant database when the central connection can read it directly (same
     * MySQL server and account), else null.
     *
     * @param  Builder<Product>  $query
     */
    private function tenantDatabaseOnCentralServer(Builder $query): ?string
    {
        $central = $query->getModel()->getConnection();
        $tenant = $this->query()->getModel()->getConnection();
        $database = (string) $tenant->getDatabaseName();

        if (! in_array($central->getDriverName(), ['mysql', 'mariadb'], true) || $tenant->getDriverName() !== $central->getDriverName()) {
            return null;
        }

        if ($database === '' || str_contains($database, '.') || str_contains($database, '`') || $central->getTablePrefix() !== '' || $tenant->getTablePrefix() !== '') {
            return null;
        }

        foreach (['host', 'port', 'unix_socket', 'username'] as $key) {
            if (($central->getConfig($key) ?? null) != ($tenant->getConfig($key) ?? null)) {
                return null;
            }
        }

        return $database;
    }

    /**
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters  search, category_id
     * @return Builder<Product>
     */
    private function applyCentralFilters(Builder $query, array $filters): Builder
    {
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $categoryId = filter_var($filters['category_id'] ?? null, FILTER_VALIDATE_INT);

        if ($search !== '') {
            CatalogSearch::nameOrSku($query, $search, 'products.name', 'products.sku');
        }

        if ($categoryId !== false && $categoryId !== null) {
            $query->whereHas('categories', static fn (Builder $categories) => $categories->where('categories.id', $categoryId));
        }

        return $query;
    }

    public function nextSortOrder(): int
    {
        return (int) $this->query()->max('sort_order') + 1;
    }

    public function saveSortOrder(array $ids): void
    {
        DB::connection($this->query()->getModel()->getConnectionName())->transaction(function () use ($ids): void {
            foreach (array_values($ids) as $position => $id) {
                $this->query()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function sortable(): Collection
    {
        return $this->query()->orderBy('sort_order')->orderByDesc('id')->get();
    }

    public function syncMarkets(StoreProduct $product, array $markets): void
    {
        StoreProductMarket::query()->where('store_product_id', $product->id)->whereNotIn('country_id', array_keys($markets))->delete();

        foreach ($markets as $countryId => $placements) {
            StoreProductMarket::query()->updateOrCreate(
                ['store_product_id' => $product->id, 'country_id' => $countryId],
                ['placements' => array_values(array_unique($placements))],
            );
        }
    }

    public function exportRows(array $filters, array $with = []): LazyCollection
    {
        return $this->centralListing($filters)->with($with)->orderBy('sort_order')->orderByDesc('id')->lazyById(200);
    }

    public function whereMatches(Builder $query, string $term): Builder
    {
        $centralIds = $this->centralIdsMatching($term);

        return $query->where(static fn (Builder $any) => $any
            ->where(static fn (Builder $own) => CatalogSearch::nameOrSku($own->where('source', StoreProductSource::Own), $term))
            ->orWhere(static fn (Builder $central) => $central->where('source', StoreProductSource::Central)->whereIn('central_product_id', $centralIds)));
    }

    public function centralIdsMatching(string $term): array
    {
        return CatalogSearch::nameOrSku(Product::query(), $term)
            ->limit(2000)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  Builder<StoreProduct>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    private function applyStatus(Builder $query, array $filters): Builder
    {
        match (StoreProductFilter::tryFrom((string) ($filters['status'] ?? ''))) {
            StoreProductFilter::Active => $query->where('is_active', true),
            StoreProductFilter::Inactive => $query->where('is_active', false),
            StoreProductFilter::Featured => $query->where('is_featured', true),
            StoreProductFilter::OutOfStock => $query->whereNotNull('stock')->where('stock', '<=', 0),
            null => $query,
        };

        $this->applyStock($query, StockFilter::tryFrom((string) ($filters['stock'] ?? '')), max(0, (int) ($filters['low_stock_threshold'] ?? 0)));

        // Image search (VEN-010): only the matched store product ids, best match first.
        if (isset($filters['image_ids']) && is_array($filters['image_ids'])) {
            $ids = array_values(array_unique(array_map('intval', $filters['image_ids'])));
            $query->whereKey($ids === [] ? [0] : $ids);
        }

        return $query;
    }

    /**
     * @param  Builder<StoreProduct>  $query
     * @return Builder<StoreProduct>
     */
    private function applyStock(Builder $query, ?StockFilter $stock, int $threshold): Builder
    {
        return match ($stock) {
            StockFilter::InStock => $query->where(static fn (Builder $inner) => $inner->whereNull('stock')->orWhere('stock', '>', 0)),
            StockFilter::LowStock => $query->where('manage_stock', true)->whereNotNull('stock')->where('stock', '>', 0)
                ->whereRaw('stock <= (CASE WHEN min_stock > 0 THEN min_stock ELSE ? END)', [$threshold]),
            StockFilter::OutOfStock => $query->whereNotNull('stock')->where('stock', '<=', 0),
            null => $query,
        };
    }

    public function applySort(Builder $query, StoreProductSort $sort, array $rankedIds = []): Builder
    {
        if ($rankedIds !== []) {
            $cases = implode(' ', array_map(static fn (int $id, int $rank): string => 'WHEN '.$id.' THEN '.$rank, array_values($rankedIds), array_keys(array_values($rankedIds))));

            return $query->orderByRaw('CASE id '.$cases.' ELSE '.count($rankedIds).' END')->orderByDesc('id');
        }

        return match ($sort) {
            StoreProductSort::Manual => $query->orderBy('sort_order')->orderByDesc('id'),
            StoreProductSort::Newest => $query->orderByDesc('created_at')->orderByDesc('id'),
            StoreProductSort::Oldest => $query->orderBy('created_at')->orderBy('id'),
            StoreProductSort::BestSelling => $query->orderByDesc('sold_count')->orderByDesc('id'),
            StoreProductSort::StockLow => $query->orderByRaw('stock IS NULL')->orderBy('stock')->orderByDesc('id'),
        };
    }

    public function stockCounts(int $threshold, StoreProductSource $source): array
    {
        $row = $this->query()
            ->where('source', $source->value)
            ->toBase()
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END), 0) AS active,'
                .' COALESCE(SUM(CASE WHEN is_featured = ? THEN 1 ELSE 0 END), 0) AS featured,'
                .' COALESCE(SUM(CASE WHEN manage_stock = ? AND stock IS NOT NULL AND stock > 0 AND stock <= (CASE WHEN min_stock > 0 THEN min_stock ELSE ? END) THEN 1 ELSE 0 END), 0) AS low_stock,'
                .' COALESCE(SUM(CASE WHEN stock IS NOT NULL AND stock <= 0 THEN 1 ELSE 0 END), 0) AS out_of_stock',
                [true, true, true, $threshold])
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'featured' => (int) ($row->featured ?? 0),
            'low_stock' => (int) ($row->low_stock ?? 0),
            'out_of_stock' => (int) ($row->out_of_stock ?? 0),
        ];
    }

    /**
     * @param  Builder<StoreProduct>  $query
     * @return Builder<StoreProduct>
     */
    private function applySection(Builder $query, OwnProductSection $section): Builder
    {
        return match ($section) {
            OwnProductSection::NewIn => $query->latest('created_at')->orderByDesc('id'),
            OwnProductSection::Featured => $query->where('is_featured', true)->orderBy('sort_order')->orderByDesc('id'),
            OwnProductSection::BestSellers => $query->where('sold_count', '>', 0)->orderByDesc('sold_count')->orderByDesc('id'),
        };
    }

    public function hasAny(): bool
    {
        return $this->query()->exists();
    }

    public function placementRows(): Collection
    {
        return $this->query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'source', 'central_product_id', 'category_ids', 'store_category_ids', 'badge_ids', 'sort_order', 'is_active']);
    }

    public function placementData(): array
    {
        $decode = static function (mixed $json): ?array {
            if ($json === null) {
                return null;
            }

            $value = json_decode((string) $json, true);

            return is_array($value) ? $value : null;
        };
        $rows = [];

        foreach ($this->query()->toBase()->orderBy('sort_order')->orderBy('id')->get(['id', 'source', 'central_product_id', 'category_ids', 'store_category_ids', 'badge_ids']) as $row) {
            $rows[(int) $row->id] = [
                'id' => (int) $row->id,
                'source' => (string) $row->source,
                'central_product_id' => $row->central_product_id !== null ? (int) $row->central_product_id : null,
                'category_ids' => $decode($row->category_ids),
                'store_category_ids' => $decode($row->store_category_ids),
                'badge_ids' => $decode($row->badge_ids),
            ];
        }

        return $rows;
    }

    public function centralCategoryMap(array $centralIds): array
    {
        return $this->pivotMap('category_product', 'category_id', $centralIds, static fn ($query) => $query
            ->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->whereNull('categories.deleted_at'));
    }

    public function centralBadgeMap(array $centralIds): array
    {
        return $this->pivotMap('product_badge_product', 'product_badge_id', $centralIds);
    }

    public function findManyKeyed(array $ids): Collection
    {
        return $ids === [] ? new Collection : $this->query()->whereKey($ids)->get()->keyBy('id');
    }

    /**
     * @param  list<int>  $centralIds
     * @param  (callable(QueryBuilder): mixed)|null  $scope
     * @return array<int, list<int>>
     */
    private function pivotMap(string $table, string $column, array $centralIds, ?callable $scope = null): array
    {
        $map = [];

        foreach (array_chunk(array_values(array_unique($centralIds)), 1000) as $chunk) {
            $query = DB::connection((new Product)->getConnectionName())->table($table)->whereIn($table.'.product_id', $chunk);

            if ($scope !== null) {
                $scope($query);
            }

            foreach ($query->get([$table.'.product_id', $table.'.'.$column]) as $row) {
                $map[(int) $row->product_id][] = (int) $row->{$column};
            }
        }

        return array_map(static fn (array $ids): array => array_values(array_unique($ids)), $map);
    }

    public function adjustSoldCounts(array $units, int $sign): void
    {
        foreach ($units as $id => $quantity) {
            $delta = (int) $quantity;

            if ($delta <= 0) {
                continue;
            }

            $this->query()->whereKey((int) $id)->update(['sold_count' => $sign >= 0
                ? DB::raw('sold_count + '.$delta)
                : DB::raw('GREATEST(CAST(sold_count AS SIGNED) - '.$delta.', 0)')]);
        }
    }
}
