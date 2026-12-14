<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\AttributeOption;
use App\Modules\Catalog\Models\Category;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\DTOs\Catalog\ListingQuery;
use App\Modules\Storefront\DTOs\Catalog\ListingResult;
use App\Modules\Storefront\Enums\ListingKind;
use App\Modules\Storefront\Enums\ListingSort;
use App\Modules\Storefront\Enums\SalesPeriod;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\SwatchColor;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Listings, search and home rails over the ProductIndex (all sellable in the shopping
 * country): scope per entry point, filters, sort, page + facets of the whole result.
 *
 *   best selling = units sold in the period (paid orders), then lifetime sold count
 *   new in       = the New-in badge list first (its own order), then the newest store products
 *   top rated    = average ≥ 4 then review count (needs reviews)
 *   offers       = products with a discount (live flash sale or list price)
 */
class ProductListing
{
    /** @var array<string, list<int>> */
    private array $sectionIds = [];

    public function __construct(
        private readonly ProductIndex $index,
        private readonly ProductCards $cards,
        private readonly CategoryCatalog $categories,
        private readonly StorefrontCatalogRepositoryContract $repository,
        private readonly StorefrontContext $context,
    ) {}

    public function listing(ListingQuery $query, ?Category $category = null): ListingResult
    {
        $scoped = $this->scope($query, $category);

        if ($scoped === null) {
            return new ListingResult(cards: [], total: 0, page: $query->page, perPage: $query->perPage, facets: fn (): array => $this->facets([], $category));
        }

        $filtered = $this->filter(clone $scoped, $query);
        $total = (clone $filtered)->count();
        $sorted = $this->sort($filtered, $query, $category !== null && $query->sort === ListingSort::Recommended ? $this->categories->productOrder($category) : []);
        $page = $this->index->hydrate($sorted->forPage($query->page, $query->perPage)->get()->all());

        return new ListingResult(
            cards: $this->cards->make($page),
            total: $total,
            page: $query->page,
            perPage: $query->perPage,
            facets: fn (): array => $this->facets($this->facetRows($scoped), $category),
        );
    }

    /**
     * A home / related rail: the first $limit entries of a scope (no filters).
     *
     * @param  list<int>  $exclude
     * @return list<IndexEntry>
     */
    public function rail(ListingKind $kind, int $limit, ?Category $category = null, array $exclude = []): array
    {
        // An exclude list asks for the automatic newest products (Featured / Trending fallbacks), not the curated New-in list.
        $query = new ListingQuery(kind: $kind, sort: $kind->defaultSort(), perPage: $limit, period: SalesPeriod::Days30, pin: $kind === ListingKind::NewIn && $category === null && $exclude === [] ? BadgeType::NewIn : null);
        $scoped = $this->scope($query, $category);

        if ($scoped === null || $limit <= 0) {
            return [];
        }

        if ($exclude !== []) {
            $scoped->whereNotIn('i.store_product_id', $exclude);
        }

        return $this->index->hydrate($this->sort($scoped, $query)->limit($limit)->get()->all());
    }

    /**
     * Products in a live flash sale (lightning deals), ending soonest first.
     *
     * @return list<IndexEntry>
     */
    public function flashDeals(int $limit): array
    {
        // A live sale always shows its products: sold-out ones go last (their card says so).
        return $this->take($this->index->query()?->where('i.flash_live', 1)->orderByDesc('i.in_stock')->orderBy('i.flash_ends_at')->orderByDesc('i.sold_count'), $limit);
    }

    /**
     * Products whose best live discount is this flash sale ("source:id"), in stock and best sellers first.
     *
     * @return list<IndexEntry>
     */
    public function inSale(string $saleKey, int $limit): array
    {
        return $this->take($this->index->query()?->where('i.flash_live', 1)->where('i.flash_key', $saleKey)->orderByDesc('i.in_stock')->orderByDesc('i.sold_count')->orderBy('i.store_product_id'), $limit);
    }

    /**
     * Clearance: biggest list-price discounts that are not flash sales.
     *
     * @return list<IndexEntry>
     */
    public function clearance(int $limit): array
    {
        return $this->take($this->index->query()?->where('i.flash_live', 0)->whereNotNull('i.eff_discount')->where('i.in_stock', true)->orderByDesc('i.eff_discount'), $limit);
    }

    /**
     * Autocomplete: best matches of a term.
     *
     * @return list<IndexEntry>
     */
    public function suggest(string $term, int $limit = 6): array
    {
        $query = new ListingQuery(kind: ListingKind::Search, sort: ListingSort::Relevance, perPage: $limit, term: $term);
        $scoped = $this->scope($query, null);

        return $scoped === null ? [] : $this->index->hydrate($this->sort($scoped, $query)->limit($limit)->get()->all());
    }

    /**
     * First $limit rows of an ordered index query, store order breaking ties.
     *
     * @return list<IndexEntry>
     */
    private function take(?Builder $query, int $limit): array
    {
        return $query === null || $limit <= 0 ? [] : $this->index->hydrate($this->storeOrder($query)->select('i.*')->limit($limit)->get()->all());
    }

    /**
     * The rows an entry point lists before filters (null = nothing).
     */
    private function scope(ListingQuery $query, ?Category $category): ?Builder
    {
        $rows = $this->index->query();

        if ($rows === null) {
            return null;
        }

        $rows->select('i.*');
        // A non-empty pinned badge list (New in, Recommended) is the whole listing; empty = automatic (decision #226).
        $curated = $query->pin !== null ? app(BadgeShelves::class)->typeIds($query->pin) : [];

        if ($curated !== []) {
            $rows->whereIn('i.store_product_id', $curated);
        }

        return match ($query->kind) {
            ListingKind::Category => $category === null ? $rows : $this->inCategories($rows, $this->categories->scopeIds($category)),
            ListingKind::TopRated => $rows->where('i.review_count', '>', 0)->where('i.rating', '>=', 4.0),
            ListingKind::Offers => $rows->whereNotNull('i.eff_discount'),
            ListingKind::Search => $query->term === null ? null : $this->matchingTerm($rows, $query->term),
            ListingKind::BestSelling => $this->bestSellingScope($rows, $query),
            ListingKind::NewIn, ListingKind::Recommended => $rows,
            ListingKind::Trending, ListingKind::Featured => $rows->whereIn('i.store_product_id', $this->sectionIds($query->kind)),
        };
    }

    /**
     * Best-selling scope: a non-empty Best-selling badge list (store placements + platform list)
     * is the whole listing (decision #226). Without one: products with real sales (units sold in
     * the period or ever), else the in-stock products (the old Ecommet behaviour), ranked the
     * best-selling way, so the page is never empty and the home grid and this page agree.
     */
    private function bestSellingScope(Builder $rows, ListingQuery $query): Builder
    {
        $this->joinSold($rows, $query->period);
        $badge = app(BadgeShelves::class)->bestSellingIds();

        if ($badge !== []) {
            return $rows->whereIn('i.store_product_id', $badge);
        }

        $qualifying = static fn (Builder $where) => $where->where('sold.units', '>', 0)->orWhere('i.sold_count', '>', 0);

        return (clone $rows)->where($qualifying)->exists() ? $rows->where($qualifying) : $rows->where('i.in_stock', true);
    }

    private function filter(Builder $rows, ListingQuery $query): Builder
    {
        if ($query->categoryIds !== []) {
            $this->inCategories($rows, $this->expand($query->categoryIds));
        }

        $rows->when($query->priceMin !== null, static fn (Builder $q) => $q->where('i.eff_price', '>=', $query->priceMin))
            ->when($query->priceMax !== null, static fn (Builder $q) => $q->where('i.eff_price', '<=', $query->priceMax))
            ->when($query->minRating !== null, static fn (Builder $q) => $q->where('i.review_count', '>', 0)->where('i.rating', '>=', $query->minRating))
            ->when($query->inStockOnly, static fn (Builder $q) => $q->where('i.in_stock', true))
            ->when($query->addedWithinDays !== null, static fn (Builder $q) => $q->where('i.product_created_at', '>=', CarbonImmutable::now()->subDays((int) $query->addedWithinDays)->getTimestamp()))
            ->when($query->flashOnly, static fn (Builder $q) => $q->where('i.flash_live', 1))
            ->when($query->saleKey !== null, static fn (Builder $q) => $q->where('i.flash_live', 1)->where('i.flash_key', $query->saleKey))
            ->when($query->onSale, static fn (Builder $q) => $q->whereNotNull('i.eff_discount'))
            ->when($query->featuredOnly, static fn (Builder $q) => $q->where('i.featured', true))
            ->when($query->outOfStockOnly, static fn (Builder $q) => $q->where('i.in_stock', false))
            ->when($query->minDiscount !== null, static fn (Builder $q) => $q->whereRaw('COALESCE(i.eff_discount, 0) >= ?', [$query->minDiscount]));

        foreach ($query->options as $attribute => $values) {
            $rows->whereRaw('JSON_OVERLAPS(COALESCE(JSON_EXTRACT(i.option_values, ?), JSON_ARRAY()), CAST(? AS JSON))', [$this->localePath(app()->getLocale()), json_encode(array_values(array_map(static fn (mixed $value): string => $attribute.':'.$value, $values)), JSON_UNESCAPED_UNICODE)]);
        }

        return $rows;
    }

    /**
     * Orders the rows in SQL; every sort ends in store order like the old stable sort.
     *
     * @param  list<int>  $positions  store product ids in the category's own order
     */
    private function sort(Builder $rows, ListingQuery $query, array $positions = []): Builder
    {
        if ($positions !== []) {
            /* Category pages: the store's category order first (decision #74 positions), then Recommended. */
            $this->orderByList($rows, $positions);

            return $this->storeOrder($rows->orderByDesc('i.featured')->orderBy('i.sort_order')->orderByDesc('i.sold_count'));
        }

        // A pinned badge list (New in, Recommended) keeps its own order under the default sort; another sort reorders it.
        if ($query->pin !== null && in_array($query->sort, [$query->kind->defaultSort(), ListingSort::Recommended], true)) {
            $this->orderByList($rows, app(BadgeShelves::class)->typeIds($query->pin));
        }

        // Trending / Featured keep the rail's order under their default sort.
        if (in_array($query->kind, [ListingKind::Trending, ListingKind::Featured], true) && $query->sort === $query->kind->defaultSort()) {
            $this->orderByList($rows, $this->sectionIds($query->kind));
        }

        match ($query->sort) {
            ListingSort::Recommended => $rows->orderByDesc('i.featured')->orderBy('i.sort_order')->orderByDesc('i.sold_count'),
            ListingSort::Relevance => $this->orderByRelevance($rows, (string) $query->term)->orderByDesc('i.sold_count'),
            // Best-selling ranking: the Best-selling badge list first (its own order), then units sold in the period, ever, rating.
            ListingSort::BestSelling => $this->orderByList($this->joinSold($rows, $query->period), app(BadgeShelves::class)->bestSellingIds())
                ->orderByRaw('COALESCE(sold.units, 0) DESC')->orderByDesc('i.sold_count')->orderByDesc('i.rating')->orderByDesc('i.product_created_at'),
            ListingSort::Newest => $rows->orderByDesc('i.product_created_at')->orderByDesc('i.store_product_id'),
            ListingSort::PriceAsc => $rows->orderBy('i.eff_price')->orderBy('i.store_product_id'),
            ListingSort::PriceDesc => $rows->orderByDesc('i.eff_price')->orderBy('i.store_product_id'),
            ListingSort::Rating => $rows->orderByDesc('i.rating')->orderByDesc('i.review_count'),
            ListingSort::Discount => $rows->orderByRaw('COALESCE(i.eff_discount, 0) DESC')->orderByDesc('i.flash_live'),
        };

        return $this->storeOrder($rows);
    }

    /**
     * Products of the Trending / Featured page in rail order (read once per request).
     *
     * @return list<int>
     */
    private function sectionIds(ListingKind $kind): array
    {
        return $this->sectionIds[$kind->value] ??= app(BadgeSections::class)->listingIds($kind === ListingKind::Featured ? BadgeType::Featured : BadgeType::TrendingNow);
    }

    private function storeOrder(Builder $rows): Builder
    {
        return $rows->orderBy('i.sort_order')->orderBy('i.store_product_id');
    }

    /**
     * Rows in the list first, in list order (the last occurrence of a repeated id counts, as before).
     *
     * @param  list<int>  $ids
     */
    private function orderByList(Builder $rows, array $ids): Builder
    {
        $positions = array_flip($ids);

        if ($positions === []) {
            return $rows;
        }

        $sql = 'CASE i.store_product_id'.str_repeat(' WHEN ? THEN ?', count($positions)).' ELSE ? END';
        $bindings = [];

        foreach ($positions as $id => $position) {
            array_push($bindings, (int) $id, (int) $position);
        }

        return $rows->orderByRaw($sql, [...$bindings, PHP_INT_MAX]);
    }

    /**
     * Units sold in the period per product as `sold.units` (one join per query).
     */
    private function joinSold(Builder $rows, ?SalesPeriod $period): Builder
    {
        foreach ($rows->joins ?? [] as $join) {
            if ($join->table instanceof Expression && str_contains((string) $join->table->getValue($rows->getGrammar()), '`sold`')) {
                return $rows;
            }
        }

        $days = ($period ?? SalesPeriod::Days30)->value;

        return $rows->leftJoinSub($this->repository->unitsSoldQuery(CarbonImmutable::now()->subDays($days)), 'sold', 'sold.store_product_id', '=', 'i.store_product_id');
    }

    /**
     * Search: every word must appear in the name (request language) or SKU.
     */
    private function matchingTerm(Builder $rows, string $term): ?Builder
    {
        $needle = mb_strtolower(trim($term));

        if ($needle === '') {
            return null;
        }

        $haystack = 'CONCAT('.$this->nameSql().", ' ', CAST(LOWER(COALESCE(i.sku, '')) AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin)";

        foreach (preg_split('/\s+/u', $needle) ?: [] as $word) {
            if ($word !== '') {
                $rows->whereRaw('LOCATE(?, '.$haystack.') > 0', [$word]);
            }
        }

        return $rows;
    }

    /**
     * Prefix and exact name matches rank higher (1 + contains 2 + prefix 3 + exact 5).
     */
    private function orderByRelevance(Builder $rows, string $term): Builder
    {
        $needle = mb_strtolower(trim($term));

        if ($needle === '') {
            return $rows;
        }

        $name = $this->nameSql();

        return $rows->orderByRaw("(LOCATE(?, {$name}) > 0) * 2 + (LEFT({$name}, CHAR_LENGTH(?)) = ?) * 3 + ({$name} = ?) * 5 DESC", [$needle, $needle, $needle, $needle]);
    }

    /**
     * Lower-cased product name in the request language (the fallback language when missing).
     */
    private function nameSql(): string
    {
        $path = fn (string $locale): string => "JSON_EXTRACT(i.locales, '".$this->localePath($locale).".name')";

        return 'CAST(LOWER(JSON_UNQUOTE(COALESCE('.$path(app()->getLocale()).', '.$path((string) config('app.fallback_locale')).'))) AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin';
    }

    /**
     * JSON path of a language's entry (`$."en"`); language codes are letters, `_` and `-` only.
     */
    private function localePath(string $locale): string
    {
        return '$."'.(preg_match('/^[A-Za-z_-]+$/', $locale) === 1 ? $locale : 'en').'"';
    }

    /**
     * @param  list<int>  $ids
     */
    private function inCategories(Builder $rows, array $ids): Builder
    {
        return $rows->whereRaw('JSON_OVERLAPS(i.category_ids, CAST(? AS JSON))', [json_encode(array_values(array_map('intval', $ids)))]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function expand(array $ids): array
    {
        $all = [];

        foreach ($ids as $id) {
            $category = $this->categories->find($id);
            $all = [...$all, ...($category !== null ? $this->categories->scopeIds($category) : [$id])];
        }

        return array_values(array_unique($all));
    }

    /**
     * The few columns facets need of every scoped row, in store order (no entries built).
     *
     * @return list<array{price: int, in_stock: bool, discount: int|null, flash: bool, featured: bool, rating: float, reviews: int, categories: list<int>, options: array<int, list<string>>}>
     */
    private function facetRows(Builder $scoped): array
    {
        $rows = $this->storeOrder((clone $scoped)->select(['i.eff_price', 'i.in_stock', 'i.eff_discount', 'i.flash_live', 'i.featured', 'i.rating', 'i.review_count', 'i.category_ids'])
            ->selectRaw('COALESCE(JSON_EXTRACT(i.locales, ?), JSON_EXTRACT(i.locales, ?)) AS options', [$this->localePath(app()->getLocale()).'.options', $this->localePath((string) config('app.fallback_locale')).'.options']))->get();

        return $rows->map(static fn (object $row): array => [
            'price' => (int) $row->eff_price,
            'in_stock' => (bool) $row->in_stock,
            'discount' => $row->eff_discount !== null ? (int) $row->eff_discount : null,
            'flash' => (bool) $row->flash_live,
            'featured' => (bool) $row->featured,
            'rating' => (float) $row->rating,
            'reviews' => (int) $row->review_count,
            'categories' => array_map('intval', (array) json_decode((string) $row->category_ids, true)),
            'options' => (array) json_decode((string) $row->options, true),
        ])->all();
    }

    /**
     * Facets of the scoped (unfiltered) result.
     *
     * @param  list<array{price: int, in_stock: bool, discount: int|null, flash: bool, featured: bool, rating: float, reviews: int, categories: list<int>, options: array<int, list<string>>}>  $entries
     * @return array{price: list<array{value: string, label: string, count: int}>, rating: list<array{value: int, count: int}>, options: list<array{id: int, name: string, values: list<array{value: string, count: int}>}>, categories: list<array{id: int, name: string, count: int}>, in_stock: int, out_of_stock: int, stars: array<int, int>, promo: array{sale: int, flash: int, featured: int}}
     */
    private function facets(array $entries, ?Category $category): array
    {
        $options = [];
        $inStock = 0;
        $starCounts = [4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $promo = ['sale' => 0, 'flash' => 0, 'featured' => 0];

        foreach ($entries as $entry) {
            $inStock += $entry['in_stock'] ? 1 : 0;
            $promo['sale'] += $entry['discount'] !== null ? 1 : 0;
            $promo['flash'] += $entry['flash'] ? 1 : 0;
            $promo['featured'] += $entry['featured'] ? 1 : 0;

            foreach ($starCounts as $floor => $count) {
                $starCounts[$floor] += $entry['reviews'] > 0 && $entry['rating'] >= $floor ? 1 : 0;
            }

            foreach ($entry['options'] as $attribute => $values) {
                foreach ($values as $value) {
                    $options[$attribute][$value] = ($options[$attribute][$value] ?? 0) + 1;
                }
            }
        }

        $candidates = $category !== null ? $this->categories->children($category) : array_map(static fn (array $node): Category => $node['category'], $this->categories->tree());
        $categoryFacet = [];

        foreach ($candidates as $candidate) {
            $lookup = array_flip($this->categories->scopeIds($candidate));
            $count = count(array_filter($entries, static fn (array $entry): bool => array_intersect_key($lookup, array_flip($entry['categories'])) !== []));

            if ($count > 0) {
                $categoryFacet[] = ['id' => $candidate->id, 'name' => (string) $candidate->name, 'count' => $count];
            }
        }

        $ratings = [];

        foreach ([4, 3] as $stars) {
            $count = count(array_filter($entries, static fn (array $entry): bool => $entry['reviews'] > 0 && $entry['rating'] >= $stars));

            if ($count > 0) {
                $ratings[] = ['value' => $stars, 'count' => $count];
            }
        }

        $optionFacet = [];
        $attributes = $options === [] ? collect() : Attribute::query()->whereIn('id', array_keys($options))->get(['id', 'name', 'display_type'])->keyBy('id');

        foreach ($options as $attribute => $values) {
            arsort($values);
            $model = $attributes->get($attribute);
            $name = $model !== null ? (string) $model->name : '#'.$attribute;
            $type = $model?->display_type;
            $isColor = ($type instanceof BackedEnum ? $type->value : (string) $type) === 'color' || preg_match('/colou?r|لون/iu', $name) === 1;
            $optionFacet[] = [
                'id' => (int) $attribute,
                'name' => $name,
                'values' => array_map(static fn (string $value, int $count): array => ['value' => $value, 'count' => $count], array_map('strval', array_keys($values)), array_values($values)),
                'swatches' => $isColor ? $this->swatchGroups((int) $attribute, $values) : null,
            ];
        }

        $prices = array_column($entries, 'price');

        return [
            'price' => $this->priceBuckets($prices),
            /* Cheapest and dearest price (USD minor units) for range sliders. */
            'price_bounds' => $entries === [] ? null : [min($prices), max($prices)],
            'rating' => $ratings,
            'options' => $optionFacet,
            'categories' => $categoryFacet,
            'in_stock' => $inStock,
            'out_of_stock' => count($entries) - $inStock,
            'stars' => $starCounts,
            'promo' => $promo,
        ];
    }

    /**
     * Colour facet as swatches: values of the same colour (stored swatch hex, else the colour named in
     * the value) merge into one swatch that filters by all of them; values without a colour become a
     * letter swatch when they are short names. At most 48 swatches, most products first.
     *
     * @param  array<string, int>  $values  option name => product count
     * @return list<array{label: string, hex: string|null, light: bool, count: int, values: list<string>}>
     */
    private function swatchGroups(int $attributeId, array $values): array
    {
        $stored = AttributeOption::query()->where('attribute_id', $attributeId)->whereNotNull('swatch')->get(['name', 'swatch'])
            ->mapWithKeys(static fn (AttributeOption $option): array => [(string) $option->name => (string) $option->swatch])->all();
        $groups = [];

        foreach ($values as $value => $count) {
            $value = (string) $value;
            $key = SwatchColor::key($stored[$value] ?? null, $value);

            if ($key === null) {
                if (mb_strlen($value) < 2 || mb_strlen($value) > 14 || preg_match('/^[#\d\W]/u', $value) === 1) {
                    continue;
                }

                $key = 'name:'.mb_strtolower($value);
            }

            $hex = str_starts_with($key, 'name:') ? null : SwatchColor::hex($stored[$value] ?? null, $value);
            $groups[$key] ??= ['label' => $value, 'hex' => $hex, 'light' => $hex !== null && SwatchColor::isLight($hex), 'count' => 0, 'values' => []];
            $groups[$key]['count'] += $count;
            $groups[$key]['values'][] = $value;
        }

        usort($groups, static fn (array $a, array $b): int => [$a['hex'] === null, -$a['count']] <=> [$b['hex'] === null, -$b['count']]);

        return array_slice($groups, 0, 48);
    }

    /**
     * Up to four price ranges by quartile of the result's prices (USD minor bounds, display labels).
     *
     * @param  list<int>  $prices
     * @return list<array{value: string, label: string, count: int}>
     */
    private function priceBuckets(array $prices): array
    {
        sort($prices);

        if (count($prices) < 2 || $prices[0] === end($prices)) {
            return [];
        }

        $bounds = [];

        foreach ([0.25, 0.5, 0.75] as $quantile) {
            $value = $prices[(int) floor($quantile * (count($prices) - 1))];
            $value = (int) (ceil($value / 100) * 100);

            if (! in_array($value, $bounds, true) && $value > $prices[0] && $value < end($prices)) {
                $bounds[] = $value;
            }
        }

        $buckets = [];
        $lower = null;

        foreach ([...$bounds, null] as $upper) {
            $count = count(array_filter($prices, static fn (int $price): bool => ($lower === null || $price >= $lower) && ($upper === null || $price < $upper)));
            $label = match (true) {
                $lower === null => __st('catalog.filters.price_under', ['amount' => $this->context->formatMoney((int) $upper)]),
                $upper === null => __st('catalog.filters.price_over', ['amount' => $this->context->formatMoney($lower)]),
                default => $this->context->formatMoney($lower).' – '.$this->context->formatMoney($upper),
            };

            if ($count > 0) {
                $buckets[] = ['value' => ($lower ?? '').'-'.($upper !== null ? $upper - 1 : ''), 'label' => $label, 'count' => $count];
            }

            $lower = $upper;
        }

        return $buckets;
    }
}
