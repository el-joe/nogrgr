<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\AttributeOption;
use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductVariant;
use App\Modules\Catalog\Repositories\Contracts\ProductBadgeRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Commerce\DTOs\Promotions\FlashDiscount;
use App\Modules\Commerce\DTOs\Promotions\ProductRef;
use App\Modules\Commerce\DTOs\Promotions\PromotionFlashSale;
use App\Modules\Commerce\Pricing\OrderLineInput;
use App\Modules\Commerce\Pricing\OrderPricing;
use App\Modules\Commerce\Pricing\ProfitRule;
use App\Modules\Commerce\Pricing\UnitPrice;
use App\Modules\Commerce\Pricing\UnitPricing;
use App\Modules\Commerce\Services\Promotions\FlashSaleCatalog;
use App\Modules\Commerce\Services\Stock\StockReservationService;
use App\Modules\Engagement\Services\Reviews\ReviewSummaryReader;
use App\Modules\Localization\Services\StoreCountries;
use App\Modules\Localization\Services\StoreLanguages;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Support\StoreOwnCategory;
use App\Shared\Media\AssetUrl;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Writes the persistent storefront product index (decision #223) for a few store products:
 * one row per selling country, priced exactly like the cart (CartLineResolver rules: active
 * for the store, available centrally, sold in the country, StoreProductPricingService unit
 * prices, FlashSaleCatalog discounts, OrderPricing line maths). Runs in small queued chunks
 * (ReindexStoreProducts), never over the whole catalog in one go; readers only read rows.
 */
class ProductIndexer
{
    /** Store products per reindex job: small enough for a 60 s job and ~30 MB on a 2 GB server. */
    public const CHUNK = 50;

    public function __construct(
        private readonly StorefrontCatalogRepositoryContract $products,
        private readonly ProductIndexRepositoryContract $rows,
        private readonly StoreCatalogReader $reader,
        private readonly StoreProductPricingService $pricing,
        private readonly FlashSaleCatalog $flashSales,
        private readonly StockReservationService $stock,
        private readonly StoreCountries $countries,
        private readonly StoreLanguages $languages,
        private readonly ProductBadgeRepositoryContract $badges,
    ) {}

    /**
     * Re-prices these store products in every selling country of the current store and
     * replaces their rows; a product that is gone, inactive or unsellable loses its rows.
     *
     * @param  list<int>  $ids
     */
    public function reindex(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return;
        }

        $products = $this->products->activeByIds($ids);
        $rows = [];

        if ($products->isNotEmpty()) {
            $locale = app()->getLocale();
            $views = $this->reader->views($products);
            $refs = [];
            $byKey = [];
            $ownIds = [StoreProductSource::Central->value => [], StoreProductSource::Own->value => []];

            foreach ($views as $view) {
                $refs[$view->id()] = $ref = $this->ref($view);
                $byKey[$ref->key()] = $ref;
                $ownIds[$ref->source->value][] = $ref->id;
            }

            $sellable = [
                StoreProductSource::Central->value => $this->stock->sellable(StoreProductSource::Central, $ownIds[StoreProductSource::Central->value]),
                StoreProductSource::Own->value => $this->stock->sellable(StoreProductSource::Own, $ownIds[StoreProductSource::Own->value]),
            ];
            $ratings = class_exists(ReviewSummaryReader::class) ? app(ReviewSummaryReader::class)->summaries(array_keys($refs)) : [];
            $now = CarbonImmutable::now();
            $sales = $this->flashSales->all();
            $locales = $this->localeFields($products);

            foreach ($this->countries->available() as $country) {
                $countryId = (int) $country->id;
                $countrySales = $sales->filter(static fn (PromotionFlashSale $sale): bool => $sale->appliesToCountry($countryId));
                $liveSales = $countrySales->filter(static fn (PromotionFlashSale $sale): bool => $sale->isLive($now))->keyBy(static fn (PromotionFlashSale $sale): string => $sale->key())->all();
                $discounts = $this->flashSales->discountsFor(array_values($byKey), $countryId, $now);
                // Badges that have their own list for this country: there the country rows replace the default ones.
                $countryLists = array_flip($this->badges->badgeIdsWithCountryList($countryId));

                foreach ($views as $view) {
                    $ref = $refs[$view->id()];
                    $flash = $discounts[$ref->key()] ?? null;
                    $base = $this->priceView($view, $ref, $countryId, null, $sellable[$ref->source->value], null);

                    if ($base === null) {
                        continue;
                    }

                    $sale = $flash !== null ? ($liveSales[$flash->source->value.':'.$flash->flashSaleId] ?? null) : null;
                    $onFlash = $flash !== null && $sale !== null ? $this->priceView($view, $ref, $countryId, $flash, $sellable[$ref->source->value], null) : null;
                    $rows[] = $this->row($view, $countryId, $base, $onFlash, $sale, $flash, $countrySales->all(), $ref, $now, $countryLists, $ratings, $locales[$view->id()] ?? []);
                }
            }

            app()->setLocale($locale);
        }

        $this->rows->replace($ids, $rows);
    }

    /**
     * Prices one loaded product for the country (product page, live).
     *
     * @return array{price: int, regular: int, compare: int|null, flash: FlashDiscount|null, variants: array<int, array{price: int, regular: int, compare: int|null, stock: int|null}>, in_stock: bool, stock_left: int|null}|null
     */
    public function price(StoreProductView $view, int $countryId, ?int $visibilityCountryId): ?array
    {
        $ref = $this->ref($view);
        $flash = $this->flashSales->discountsFor([$ref], $countryId)[$ref->key()] ?? null;
        $sellable = $this->stock->sellable($ref->source, [$ref->id]);

        return $this->priceView($view, $ref, $countryId, $flash, $sellable, $visibilityCountryId ?? $countryId);
    }

    /**
     * Name, slug, summary and visible label ids of each product in every store language
     * (labels are rendered when read: their texts, dates and on/off switch stay live).
     *
     * @param  Collection<int, StoreProduct>  $products
     * @return array<int, array<string, array{name: string, slug: string, summary: string|null, labels: list<int>, options: object}>>
     */
    private function localeFields($products): array
    {
        $fields = [];

        foreach ($this->languages->codes() as $code) {
            app()->setLocale($code);

            foreach ($this->reader->views($products) as $view) {
                $fields[$view->id()][$code] = [
                    'name' => $view->name,
                    'slug' => $this->slug($view),
                    'summary' => self::shortSummary($view->summary),
                    'labels' => array_map(static fn ($label): int => (int) $label->id, $view->visibleLabels()),
                    // Option names are translated: variation filters and facets use the request language's.
                    'options' => (object) $this->options($view),
                ];
            }
        }

        return $fields;
    }

    /**
     * @param  array{price: int, regular: int, compare: int|null, in_stock: bool, stock_left: int|null, variants: array<int, mixed>}  $base
     * @param  array{price: int, regular: int, compare: int|null}|null  $onFlash
     * @param  list<PromotionFlashSale>  $countrySales
     * @param  array<int, int>  $countryLists
     * @param  array<int, array{average: float, count: int}>  $ratings
     * @param  array<string, array{name: string, slug: string, summary: string|null, labels: list<int>, options: object}>  $locales
     * @return array<string, mixed>
     */
    private function row(StoreProductView $view, int $countryId, array $base, ?array $onFlash, ?PromotionFlashSale $sale, ?FlashDiscount $flash, array $countrySales, ProductRef $ref, CarbonImmutable $now, array $countryLists, array $ratings, array $locales): array
    {
        $optionValues = [];

        foreach ($locales as $code => $fields) {
            $optionValues[$code] = [];

            foreach ((array) $fields['options'] as $attributeId => $names) {
                foreach ($names as $name) {
                    $optionValues[$code][] = $attributeId.':'.$name;
                }
            }
        }

        $badgePositions = $this->badgePositions($view, $countryId, $countryLists);
        $allowed = $view->isOwn() ? array_values(array_map('intval', $view->product->country_ids ?? [])) : [];
        $boundary = null;

        // Next moment a sale covering the product starts or ends in the country: re-priced then.
        foreach ($countrySales as $candidate) {
            if (! $candidate->active || ! $candidate->covers($ref)) {
                continue;
            }

            foreach ([$candidate->startsAt, $candidate->endsAt->addSecond()] as $moment) {
                if ($moment->greaterThan($now) && ($boundary === null || $moment->lessThan($boundary))) {
                    $boundary = $moment;
                }
            }
        }

        return [
            'store_product_id' => $view->id(),
            'country_id' => $countryId,
            'visible_country_ids' => $allowed === [] ? null : json_encode($allowed),
            'sort_order' => (int) $view->product->sort_order,
            'sku' => $view->sku,
            // Host-independent (decision #192): readers rebuild the URL for their request origin.
            'image' => AssetUrl::portable($view->cardImageUrl(0)),
            'image2' => AssetUrl::portable($view->cardImageUrl(1)),
            'locales' => json_encode($locales, JSON_UNESCAPED_UNICODE),
            'price' => $base['price'],
            'regular' => $base['regular'],
            'compare' => $base['compare'],
            'discount' => IndexEntry::discountOf($base['price'], $base['compare']),
            'flash_key' => $onFlash !== null ? $sale?->key() : null,
            'flash_percentage' => $onFlash !== null ? $flash?->percentage : null,
            'flash_starts_at' => $onFlash !== null ? $sale?->startsAt->utc()->format('Y-m-d H:i:s') : null,
            'flash_ends_at' => $onFlash !== null ? $sale?->endsAt->utc()->format('Y-m-d H:i:s') : null,
            'flash_price' => $onFlash['price'] ?? null,
            'flash_regular' => $onFlash['regular'] ?? null,
            'flash_compare' => $onFlash['compare'] ?? null,
            'flash_discount' => $onFlash !== null ? IndexEntry::discountOf($onFlash['price'], $onFlash['compare']) : null,
            'flash_boundary_at' => $boundary?->utc()->format('Y-m-d H:i:s'),
            'in_stock' => $base['in_stock'],
            'stock_left' => $base['stock_left'],
            'has_variants' => count($base['variants']) > 0,
            'featured' => (bool) $view->product->is_featured,
            'sold_count' => max((int) $view->product->sold_count, (int) ($view->central->sold_count ?? 0)),
            'rating' => (float) ($ratings[$view->id()]['average'] ?? 0.0),
            'review_count' => (int) ($ratings[$view->id()]['count'] ?? 0),
            'product_created_at' => (int) $view->product->created_at?->getTimestamp(),
            'product_updated_at' => (int) max($view->product->updated_at?->getTimestamp() ?? 0, $view->central?->updated_at?->getTimestamp() ?? 0),
            'weight_grams' => $view->weightGrams > 0 ? $view->weightGrams : null,
            'category_ids' => json_encode(array_values(array_map('intval', [...$view->categoryIds, ...array_map(static fn (mixed $id): int => StoreOwnCategory::idFor((int) $id), $view->product->store_category_ids ?? [])]))),
            'badge_ids' => json_encode($badgePositions !== null ? array_keys($badgePositions) : array_values(array_map('intval', $view->product->badge_ids ?? []))),
            'badge_positions' => json_encode((object) ($badgePositions ?? [])),
            'option_values' => json_encode((object) $optionValues, JSON_UNESCAPED_UNICODE),
            'indexed_at' => $now->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Inherited badges of a product in the shopping country, badge id => position in the platform's
     * list (decision #173, the old rule): a badge with a list for this country uses that list, every
     * other badge its default list (country 0). null = the store placed the product itself
     * (`badge_ids`, decision #74), which applies in every country.
     *
     * @param  array<int, int>  $countryLists  badge ids (as keys) that have rows for the country
     * @return array<int, int>|null
     */
    private function badgePositions(StoreProductView $view, int $countryId, array $countryLists): ?array
    {
        if ($view->product->badge_ids !== null) {
            return null;
        }

        $positions = [];

        foreach ($view->central->badges ?? [] as $badge) {
            $wanted = isset($countryLists[$badge->id]) ? $countryId : ProductBadgeAssignment::ALL_COUNTRIES;

            if ((int) $badge->pivot?->getAttribute('country_id') === $wanted) {
                $positions[(int) $badge->id] = (int) $badge->pivot?->getAttribute('sort_order');
            }
        }

        return $positions;
    }

    /**
     * Same sellability rules as CartLineResolver::line(); null = not sold in the country. The
     * visibility check of own products runs only for live pricing: index rows keep the allowed
     * countries and readers filter on them.
     *
     * @param  array<string, int|null>  $sellable
     * @return array{price: int, regular: int, compare: int|null, flash: FlashDiscount|null, variants: array<int, array{price: int, regular: int, compare: int|null, stock: int|null}>, in_stock: bool, stock_left: int|null}|null
     */
    private function priceView(StoreProductView $view, ProductRef $ref, int $countryId, ?FlashDiscount $flash, array $sellable, ?int $visibilityCountryId): ?array
    {
        if (! $view->product->is_active || ! $view->available || ! $this->countries->isAvailable($countryId)) {
            return null;
        }

        $pct = $flash->percentage ?? 0.0;
        $rows = [];

        if ($view->isOwn()) {
            $allowed = $view->product->country_ids;

            // Visibility follows the detected country, not a manual pick (ORDER_FORMULAS.md §1).
            if ($visibilityCountryId !== null && $allowed !== null && $allowed !== [] && ! in_array($visibilityCountryId, array_map('intval', $allowed), true)) {
                return null;
            }

            $variants = $view->product->variants->where('is_active', true);

            if ($variants->isEmpty()) {
                $rows[0] = $this->ownRow($view->product->ownSellPrice(), $view->product->price, $pct, $flash) + ['stock' => $sellable[$ref->id.':0'] ?? null];
            }

            foreach ($variants as $variant) {
                /** @var StoreProductVariant $variant */
                $list = $variant->sale_price !== null && $variant->sale_price->isPositive() ? $variant->price : ($variant->price === null ? $view->product->price : null);
                $rows[$variant->id] = $this->ownRow($variant->ownSellPrice() ?? $view->product->ownSellPrice(), $list, $pct, $flash) + ['stock' => $sellable[$ref->id.':'.$variant->id] ?? null];
            }
        } else {
            $targets = $view->variants === [] ? [null] : $view->variants;

            foreach ($targets as $variant) {
                $unit = $this->pricing->unitForView($view, $variant?->id(), $countryId);

                if ($unit === null) {
                    continue;
                }

                $list = $variant === null || $variant->central->price === null ? $view->central?->compareAtPrice() : null;
                $weight = $variant !== null ? $variant->weightGrams : $view->weightGrams;
                $rows[$variant?->id() ?? 0] = $this->catalogRow($unit, $list, $view->costBasis(), $weight, $pct, $flash)
                    + ['stock' => $sellable[$ref->id.':'.($variant?->id() ?? 0)] ?? null];
            }
        }

        if ($rows === []) {
            return null;
        }

        $cheapest = collect($rows)->sortBy('price')->first();
        $inStock = collect($rows)->contains(static fn (array $row): bool => $row['stock'] === null || $row['stock'] > 0);
        $stockLeft = collect($rows)->contains(static fn (array $row): bool => $row['stock'] === null) ? null : (int) collect($rows)->sum('stock');

        return [
            'price' => $cheapest['price'],
            'regular' => $cheapest['regular'],
            'compare' => $cheapest['compare'],
            'flash' => $flash,
            'variants' => array_key_exists(0, $rows) && count($rows) === 1 ? [] : $rows,
            'in_stock' => $inStock,
            'stock_left' => $stockLeft,
        ];
    }

    /**
     * @return array{price: int, regular: int, compare: int|null}
     */
    private function catalogRow(UnitPrice $unit, ?Money $listPrice, ?Money $costBasis, int $weight, float $pct, ?FlashDiscount $flash): array
    {
        $line = OrderPricing::item(OrderLineInput::catalog('card', $unit, 1, $weight, $pct, $flash?->source));
        $regular = $line->displaySubtotal()->minor;
        $compare = null;

        if ($pct > 0) {
            $compare = $regular;
        } elseif ($listPrice !== null && $costBasis !== null && $listPrice->greaterThan($costBasis)) {
            // Same profit and fixed shipping on top of the central list price.
            $compare = UnitPricing::unitPrice($listPrice, ProfitRule::fixed($unit->profitAmount->toFloat()), $unit->fixedShipping)->displayPrice()->minor;
        }

        return ['price' => $line->grandTotal->minor, 'regular' => $regular, 'compare' => $compare];
    }

    /**
     * @return array{price: int, regular: int, compare: int|null}
     */
    private function ownRow(Money $sell, ?Money $listPrice, float $pct, ?FlashDiscount $flash): array
    {
        $line = OrderPricing::item(OrderLineInput::own('card', $sell, 1, $pct, $flash?->source));
        $regular = $line->displaySubtotal()->minor;
        $compare = $pct > 0 ? $regular : ($listPrice !== null && $listPrice->greaterThan($sell) ? UnitPricing::ownProduct($listPrice)->displayPrice()->minor : null);

        return ['price' => $line->grandTotal->minor, 'regular' => $regular, 'compare' => $compare];
    }

    /**
     * @return array<int, list<string>>
     */
    private function options(StoreProductView $view): array
    {
        $options = [];

        foreach ($view->variants as $variant) {
            foreach ($variant->central->options as $option) {
                /** @var AttributeOption $option */
                $options[$option->attribute_id][] = (string) $option->name;
            }
        }

        return array_map(static fn (array $names): array => array_values(array_unique($names)), $options);
    }

    private function slug(StoreProductView $view): string
    {
        $slug = $view->product->slug ?: ($view->central->slug ?? '');

        return $slug !== '' ? $slug : (Str::slug($view->name) ?: 'p');
    }

    private function ref(StoreProductView $view): ProductRef
    {
        return $view->isOwn() ? ProductRef::own($view->id()) : ProductRef::central((int) $view->product->central_product_id);
    }

    /**
     * One-line plain-text summary shown under the card name (Elora v1 card 1:20600).
     */
    private static function shortSummary(?string $summary): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $summary), ENT_QUOTES | ENT_HTML5)));

        return $text === '' ? null : mb_substr($text, 0, 80);
    }
}
