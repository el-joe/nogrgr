<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Catalog\Services\LabelRenderer;
use App\Modules\Commerce\DTOs\Promotions\FlashDiscount;
use App\Modules\Localization\Services\StoreCountries;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\StoreAssetOrigin;
use App\Shared\Media\AssetUrl;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The storefront product index of the shopping country (decision #224): every product the
 * store sells there, priced exactly like the cart. Rows are written by ProductIndexer when a
 * product, price, stock, sale, badge or review changes (queued, a few products at a time);
 * this class only reads them with SQL (listing pages page, filter and sort in the database
 * through query()), so no request ever builds or waits for an index. Flash prices switch at
 * read time; labels are rendered on read (live texts, delivery dates, language).
 */
class ProductIndex
{
    /** Lifetime of the storefront taxonomy snapshot (StoreTaxonomyReader::cacheSnapshot). */
    public const TTL = 300;

    /** @var array<string, array<int, IndexEntry|null>> rows already read in this request, per country / visitor country / language, by store product id */
    private array $memo = [];

    /** @var list<int>|null */
    private ?array $categoryIds = null;

    /** @var array<int, ProductLabel> */
    private array $labelModels = [];

    private ?string $now = null;

    public function __construct(
        private readonly ProductIndexRepositoryContract $rows,
        private readonly ProductIndexer $indexer,
        private readonly StoreCountries $countries,
        private readonly StorefrontContext $context,
        private readonly LabelRenderer $labelRenderer,
        private readonly LabelValues $labelValues,
    ) {}

    /**
     * Rows sellable in the shopping country for the visitor's country, as table `i` with the
     * prices in effect now (`eff_price`, `eff_regular`, `eff_compare`, `eff_discount`,
     * `flash_live`); null = nothing to sell (no / unavailable country, store not indexed yet).
     */
    public function query(): ?Builder
    {
        $countryId = $this->context->countryId();

        if ($countryId === null || ! $this->countries->isAvailable($countryId)) {
            return null;
        }

        return $this->rows->listing($countryId, $this->context->visibilityCountryId() ?? $countryId, $this->now());
    }

    public function entry(int $id): ?IndexEntry
    {
        return $this->entriesFor([$id])[$id] ?? null;
    }

    /**
     * The sellable ones of these products, keyed by id, in the given order.
     *
     * @param  list<int>  $ids
     * @return array<int, IndexEntry>
     */
    public function entriesFor(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $scope = $this->scope();
        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists($id, $this->memo[$scope] ?? [])));

        if ($missing !== []) {
            foreach ($missing as $id) {
                $this->memo[$scope][$id] = null;
            }

            foreach (array_chunk($missing, 1000) as $chunk) {
                $query = $this->query();
                $this->hydrate($query === null ? [] : $query->whereIn('i.store_product_id', $chunk)->get()->all());
            }
        }

        $entries = [];

        foreach ($ids as $id) {
            if ($this->memo[$scope][$id] !== null) {
                $entries[$id] = $this->memo[$scope][$id];
            }
        }

        return $entries;
    }

    /**
     * Ids of every sellable product, in store order (image search candidates).
     *
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map('intval', $this->ordered($this->query())?->pluck('i.store_product_id')->all() ?? []);
    }

    /**
     * Every category id the sellable products are placed in (central ids and StoreOwnCategory
     * negative ids), without reading the products: the header menu and category browser need only this.
     *
     * @return list<int>
     */
    public function categoryIds(): array
    {
        if ($this->categoryIds !== null) {
            return $this->categoryIds;
        }

        $countryId = $this->context->countryId();

        return $this->categoryIds = $countryId === null || ! $this->countries->isAvailable($countryId)
            ? []
            : $this->rows->categoryIds($countryId, $this->context->visibilityCountryId() ?? $countryId);
    }

    /**
     * Number of sellable products placed in any of these categories.
     *
     * @param  list<int>  $categoryIds
     */
    public function countInCategories(array $categoryIds): int
    {
        return $this->inCategories($this->query(), $categoryIds)?->count() ?? 0;
    }

    /**
     * Card image of the first product (store order) in any of these categories whose image is
     * not one of $except (absolute URLs, as entries carry them); null when none.
     *
     * @param  list<int>  $categoryIds
     * @param  list<string>  $except
     */
    public function imageInCategories(array $categoryIds, array $except = []): ?string
    {
        $query = $this->ordered($this->inCategories($this->query(), $categoryIds))?->whereNotNull('i.image');

        if ($query !== null && $except !== []) {
            $query->whereNotIn('i.image', array_map(static fn (string $url): string => (string) AssetUrl::portable($url), $except));
        }

        $image = $query?->value('i.image');

        return $image !== null ? AssetUrl::absolute((string) $image, StoreAssetOrigin::current()) : null;
    }

    /**
     * Id, slug and last change of the first $limit products in store order (sitemap).
     *
     * @return list<array{id: int, slug: string, updated: int}>
     */
    public function sitemapEntries(int $limit): array
    {
        $rows = $this->ordered($this->query())?->limit($limit)->get(['store_product_id', 'locales', 'product_updated_at']) ?? collect();

        return $rows->map(fn (object $row): array => [
            'id' => (int) $row->store_product_id,
            'slug' => (string) ($this->localeFields((string) $row->locales)['slug'] ?? 'p'),
            'updated' => (int) $row->product_updated_at,
        ])->all();
    }

    /**
     * Turns rows of query() into entries (labels rendered for the shopping country and language).
     *
     * @param  iterable<object>  $rows
     * @return list<IndexEntry>
     */
    public function hydrate(iterable $rows): array
    {
        $decoded = [];
        $labelIds = [];

        foreach ($rows as $row) {
            $fields = $this->localeFields((string) $row->locales);
            $decoded[] = [$row, $fields];

            foreach ($fields['labels'] ?? [] as $id) {
                $labelIds[(int) $id] = true;
            }
        }

        $this->loadLabels(array_keys($labelIds));
        $origin = StoreAssetOrigin::current();
        $countryId = (int) $this->context->countryId();
        $scope = $this->scope();
        $entries = [];

        foreach ($decoded as [$row, $fields]) {
            $stockLeft = $row->stock_left !== null ? (int) $row->stock_left : null;
            $live = (bool) $row->flash_live;
            $entries[] = $this->memo[$scope][(int) $row->store_product_id] = new IndexEntry(
                id: (int) $row->store_product_id,
                name: (string) ($fields['name'] ?? ''),
                slug: (string) ($fields['slug'] ?? 'p'),
                sku: $row->sku,
                image: AssetUrl::absolute($row->image, $origin),
                image2: AssetUrl::absolute($row->image2, $origin),
                price: (int) $row->eff_price,
                regular: (int) $row->eff_regular,
                compare: $row->eff_compare !== null ? (int) $row->eff_compare : null,
                flash: $live ? [
                    'key' => (string) $row->flash_key,
                    'percentage' => (float) $row->flash_percentage,
                    'starts_at' => self::iso((string) $row->flash_starts_at),
                    'ends_at' => self::iso((string) $row->flash_ends_at),
                ] : null,
                inStock: (bool) $row->in_stock,
                hasVariants: (bool) $row->has_variants,
                categoryIds: self::json($row->category_ids),
                badgeIds: self::json($row->badge_ids),
                options: (array) ($fields['options'] ?? []),
                featured: (bool) $row->featured,
                soldCount: (int) $row->sold_count,
                rating: (float) $row->rating,
                reviewCount: (int) $row->review_count,
                createdAt: (int) $row->product_created_at,
                updatedAt: (int) $row->product_updated_at,
                sortOrder: (int) $row->sort_order,
                stockLeft: $stockLeft,
                weightGrams: $row->weight_grams !== null ? (int) $row->weight_grams : null,
                summary: $fields['summary'] ?? null,
                badgePositions: self::json($row->badge_positions),
                labels: $this->renderLabels($fields['labels'] ?? [], $countryId, $stockLeft),
            );
        }

        return $entries;
    }

    /**
     * Orders query() rows in store order (the tie-break of every listing sort).
     */
    public function ordered(?Builder $query): ?Builder
    {
        return $query?->orderBy('i.sort_order')->orderBy('i.store_product_id');
    }

    /**
     * Prices one loaded product for the country (product page, live).
     *
     * @return array{price: int, regular: int, compare: int|null, flash: FlashDiscount|null, variants: array<int, array{price: int, regular: int, compare: int|null, stock: int|null}>, in_stock: bool, stock_left: int|null}|null
     */
    public function price(StoreProductView $view, int $countryId): ?array
    {
        return $this->indexer->price($view, $countryId, $this->context->visibilityCountryId());
    }

    /**
     * Labels of a product as shown in the country (decision #175): the platform's labels the store
     * did not hide, placeholders resolved. The labels came with the batched central read
     * (StoreCatalogReader::relations()); nothing is queried here.
     *
     * @return list<array{id: int, icon: string|null, text: string}>
     */
    public function labels(StoreProductView $view, int $countryId, ?int $stockLeft): array
    {
        $labels = $view->visibleLabels();

        return $labels === [] ? [] : $this->labelRenderer->render($labels, $countryId, $this->labelValues->forProduct($countryId, $stockLeft));
    }

    /**
     * Bumps the storefront cache version of one store (or of every store without an id): the
     * cached taxonomy snapshot (StoreTaxonomyReader) is re-read on the next request.
     */
    public static function bump(?int $tenantId = null): void
    {
        $key = 'sf:index:ver:'.($tenantId ?? 'all');
        $cache = app('cache')->store();

        $cache->put($key, ((int) $cache->get($key, 0)) + 1, 86400 * 30);
    }

    /**
     * Cache key of storefront data of the current store that every bump() must refresh
     * (the taxonomy snapshot); null outside a store.
     */
    public static function versionedKey(string $name): ?string
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $tenant = (string) tenant()?->getTenantKey();
        $cache = app('cache')->store();
        $version = ((int) $cache->get('sf:index:ver:all', 0)).'.'.((int) $cache->get('sf:index:ver:'.$tenant, 0));

        return 'sf:'.$name.':'.$version.':'.$tenant;
    }

    /**
     * Name, slug, summary and label ids in the request language (fallback language, else the first stored).
     *
     * @return array{name?: string, slug?: string, summary?: string|null, labels?: list<int>, options?: array<int, list<string>>}
     */
    private function localeFields(string $json): array
    {
        $locales = json_decode($json, true);

        if (! is_array($locales) || $locales === []) {
            return [];
        }

        return $locales[app()->getLocale()] ?? $locales[(string) config('app.fallback_locale')] ?? reset($locales);
    }

    /**
     * @param  list<int>  $ids
     */
    private function loadLabels(array $ids): void
    {
        $missing = array_values(array_diff($ids, array_keys($this->labelModels)));

        if ($missing !== []) {
            $this->labelModels += ProductLabel::query()->whereIn('id', $missing)->get()->keyBy('id')->all();
        }
    }

    /**
     * @param  list<int>  $ids  visible labels of the product when it was indexed, in label order
     * @return list<array{id: int, icon: string|null, text: string}>
     */
    private function renderLabels(array $ids, int $countryId, ?int $stockLeft): array
    {
        $labels = array_values(array_filter(array_map(fn (mixed $id): ?ProductLabel => $this->labelModels[(int) $id] ?? null, $ids)));

        if ($labels === []) {
            return [];
        }

        // Admin re-ordering applies without a reindex (stable: the stored order breaks ties).
        usort($labels, static fn (ProductLabel $a, ProductLabel $b): int => $a->sort_order <=> $b->sort_order);

        return $this->labelRenderer->render($labels, $countryId, $this->labelValues->forProduct($countryId, $stockLeft));
    }

    /**
     * @param  list<int>  $categoryIds
     */
    private function inCategories(?Builder $query, array $categoryIds): ?Builder
    {
        return $query?->whereRaw('JSON_OVERLAPS(i.category_ids, CAST(? AS JSON))', [json_encode(array_values(array_map('intval', $categoryIds)))]);
    }

    private function scope(): string
    {
        return $this->context->countryId().':'.$this->context->visibilityCountryId().':'.app()->getLocale();
    }

    private function now(): string
    {
        return $this->now ??= CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
    }

    private static function iso(string $utc): string
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone((string) config('app.timezone'))->toIso8601String();
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function json(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
