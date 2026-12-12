<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\DTOs\Vendor\StoreVariantView;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\AttributeOption;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\StoreProductVariant;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Commerce\Support\ProductWeight;
use App\Modules\Engagement\Services\Reviews\ReviewSummaryReader;
use App\Modules\Shipping\DTOs\ShippingQuoteRequest;
use App\Modules\Shipping\Services\DeliveryEstimateService;
use App\Modules\Shipping\Services\DeliveryPopupService;
use App\Modules\Shipping\Services\ShippingQuoteService;
use App\Modules\Shipping\Services\ShippingSettingsService;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\DTOs\Catalog\ProductCardData;
use App\Modules\Storefront\DTOs\Catalog\ProductPageData;
use App\Modules\Storefront\Enums\ListingKind;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\StoreAssetOrigin;
use App\Shared\Media\AssetUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Product details page: the product as the cart sees it in the shopping country (null =
 * not sold there / inactive → 404), live prices per variant, delivery estimate + popup
 * days, free-shipping threshold, review summary and the related rail.
 */
class ProductPageService
{
    /** "You might also like" page size: Ecommet shows 3 rows of 5 + See More (1:3380), the other families one rail. */
    public const RELATED_ECOMMET = 15;

    public const RELATED = 10;

    public function __construct(
        private readonly StorefrontCatalogRepositoryContract $repository,
        private readonly StoreCatalogReader $reader,
        private readonly ProductIndex $index,
        private readonly ProductListing $listing,
        private readonly ProductCards $cards,
        private readonly CategoryCatalog $categories,
        private readonly StorefrontContext $context,
        private readonly DeliveryEstimateService $estimates,
        private readonly DeliveryPopupService $popup,
        private readonly ShippingQuoteService $shipping,
        private readonly ShippingSettingsService $settings,
    ) {}

    public function find(int $id, ?int $variantId = null, int $relatedPages = 1): ?ProductPageData
    {
        $countryId = $this->context->countryId();
        $product = $countryId !== null ? $this->repository->findActive($id) : null;

        if ($product === null || $countryId === null) {
            return null;
        }

        $view = $this->reader->view($product);
        $priced = $this->index->price($view, $countryId);

        if ($priced === null) {
            return null;
        }

        $variants = $this->variants($view, $priced['variants']);
        $requested = collect($variants)->firstWhere('id', $variantId);
        // A sold-out variant in ?variant= falls back to the first in-stock one (all sold out: the requested / first, shown disabled).
        $selected = ($requested !== null && $requested['in_stock'] ? $requested : null) ?? collect($variants)->first(static fn (array $variant): bool => $variant['in_stock']) ?? $requested ?? ($variants[0] ?? null);
        $category = $this->categories->primaryFor($view->categoryIds);
        $entry = new IndexEntry($view->id(), $view->name, '', $view->sku, null, null, $priced['price'], $priced['regular'], $priced['compare'], null, $priced['in_stock'], $variants !== [], [], [], [], false, 0, 0, 0, 0, 0, 0);
        $slug = $view->product->slug ?: ($view->central->slug ?? '');
        $slug = $slug !== '' ? $slug : (Str::slug($view->name) ?: 'p');
        $flash = $priced['flash'] !== null ? $this->index->entry($view->id())?->flash : null;
        $images = $view->imageUrls;
        $media = $view->media !== [] ? $view->media : array_map(static fn (string $url): array => ['type' => 'image', 'url' => $url, 'poster' => null], $images);

        $variantImages = $view->isOwn() ? $view->product->variants->map(static fn ($variant): ?string => OwnProductService::variantImageUrl($variant))->filter() : collect($view->variants)->map(static fn ($variantView): ?string => $variantView->imageUrl)->filter();

        foreach ($variantImages as $variantImage) {
            if (! in_array($variantImage, $images, true)) {
                $images[] = $variantImage;
                $media[] = ['type' => 'image', 'url' => $variantImage, 'poster' => null];
            }
        }

        // Store uploads on the host the shopper asked (custom domain / sub-domain, port, scheme), like the cached cards (decision #192).
        $origin = StoreAssetOrigin::current();
        $images = array_map(static fn (string $url): string => (string) AssetUrl::rebase($url, $origin), $images);
        $media = array_map(static fn (array $item): array => ['url' => (string) AssetUrl::rebase((string) $item['url'], $origin), 'poster' => AssetUrl::rebase($item['poster'] ?? null, $origin)] + $item, $media);

        $stock = $selected !== null ? ($priced['variants'][$selected['id']]['stock'] ?? null) : null;
        $perPage = $this->relatedPerPage();
        $indexed = $this->index->entry($view->id());
        $badge = $indexed !== null && $indexed->badgeIds !== [] ? app(BadgeShelves::class)->forProduct($indexed->badgeIds) : null;
        $related = $this->related($view->id(), $category, 0, $perPage * max(1, $relatedPages));
        $extra = $this->extraRails($view->id(), $related['cards']);

        return new ProductPageData(
            view: $view,
            name: $view->name,
            slug: $slug,
            url: ProductCards::url($view->id(), $slug),
            description: $view->description,
            summary: $view->summary,
            images: $images,
            price: $selected['price'] ?? $this->context->formatMoney($priced['price']),
            priceMinor: $selected['price_minor'] ?? $priced['price'],
            compare: $selected !== null ? $selected['compare'] : ($priced['compare'] !== null && $priced['compare'] > $priced['price'] ? $this->context->formatMoney($priced['compare']) : null),
            discount: $selected !== null ? $selected['discount'] : $entry->discount(),
            flash: $flash ?? ($priced['flash'] !== null ? ['percentage' => $priced['flash']->percentage, 'starts_at' => '', 'ends_at' => ''] : null),
            inStock: $selected !== null ? $selected['in_stock'] : $priced['in_stock'],
            stock: $stock,
            attributes: $this->attributes($view),
            variants: $variants,
            selectedVariantId: $selected['id'] ?? null,
            breadcrumbs: $category !== null ? $this->categories->ancestry($category) : [],
            category: $category,
            bestSelling: $this->isBestSelling($view->id(), (int) $view->product->sold_count),
            soldCount: max((int) $view->product->sold_count, (int) ($view->central->sold_count ?? 0)),
            delivery: $this->delivery($countryId, (int) $view->weightGrams),
            deliveryDays: $this->settings->get()->showDeliveryPopup ? $this->popup->forStorefront($countryId) : [],
            freeShippingGrams: $this->shipping->freeShippingThreshold($countryId),
            reviews: $this->reviews($view->id()),
            related: $related['cards'],
            favorited: false,
            metaTitle: $view->product->meta_title ?: ($view->overrideText('meta_title') ?? $view->central->meta_title ?? null),
            metaDescription: $view->product->meta_description ?: ($view->overrideText('meta_description') ?? $view->central->meta_description ?? $view->summary),
            media: $media,
            relatedMore: $related['more'],
            alsoViewed: $extra['also_viewed'],
            recommended: $extra['recommended'],
            explore: $extra['explore'],
            weightGrams: $view->weightGrams,
            showWeight: ProductWeight::shown(),
            badge: $badge !== null ? (string) $badge->name : null,
            badgeType: $badge?->type->value,
            labels: $this->index->labels($view, $countryId, $priced['stock_left']),
        );
    }

    /**
     * @param  array<int, array{price: int, regular: int, compare: int|null, stock: int|null}>  $prices
     * @return list<array{id: int, label: string, options: array<int, int>, price: string, compare: string|null, discount: int|null, price_minor: int, compare_minor: int|null, stock: int|null, in_stock: bool, image: string|null}>
     */
    private function variants(StoreProductView $view, array $prices): array
    {
        $rows = [];

        if ($view->isOwn()) {
            foreach ($view->product->variants->where('is_active', true) as $variant) {
                /** @var StoreProductVariant $variant */
                if (isset($prices[$variant->id])) {
                    $rows[] = $this->variantRow($variant->id, (string) $variant->title, [0 => $variant->id], $prices[$variant->id], OwnProductService::variantImageUrl($variant));
                }
            }

            return $rows;
        }

        foreach ($view->variants as $variant) {
            /** @var StoreVariantView $variant */
            if (isset($prices[$variant->id()])) {
                $options = [];

                foreach ($variant->central->options as $option) {
                    /** @var AttributeOption $option */
                    $options[$option->attribute_id] = $option->id;
                }

                $rows[] = $this->variantRow($variant->id(), $variant->label, $options, $prices[$variant->id()], $variant->imageUrl);
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, int>  $options
     * @param  array{price: int, regular: int, compare: int|null, stock: int|null}  $price
     * @return array{id: int, label: string, options: array<int, int>, price: string, compare: string|null, discount: int|null, price_minor: int, compare_minor: int|null, stock: int|null, in_stock: bool, image: string|null}
     */
    private function variantRow(int $id, string $label, array $options, array $price, ?string $image): array
    {
        $compare = $price['compare'] !== null && $price['compare'] > $price['price'] ? $price['compare'] : null;

        return [
            'id' => $id,
            'label' => $label,
            'options' => $options,
            'price' => $this->context->formatMoney($price['price']),
            'compare' => $compare !== null ? $this->context->formatMoney($compare) : null,
            'discount' => $compare !== null ? (int) round(($compare - $price['price']) / $compare * 100) : null,
            'price_minor' => $price['price'],
            'compare_minor' => $compare,
            'stock' => $price['stock'],
            'in_stock' => $price['stock'] === null || $price['stock'] > 0,
            'image' => AssetUrl::rebase($image, StoreAssetOrigin::current()),
        ];
    }

    /**
     * Variation pickers: central attributes of the variants (colour swatches when the
     * options carry one); own products get one picker of their variant titles.
     *
     * @return list<array{id: int, name: string, swatch: bool, options: list<array{id: int, name: string, swatch: string|null}>}>
     */
    private function attributes(StoreProductView $view): array
    {
        if ($view->isOwn()) {
            $options = $view->product->variants->where('is_active', true)
                ->map(static fn (StoreProductVariant $variant): array => ['id' => $variant->id, 'name' => (string) $variant->title, 'swatch' => null])
                ->values()->all();

            return $options === [] ? [] : [['id' => 0, 'name' => __st('product.option'), 'swatch' => false, 'options' => $options]];
        }

        $groups = [];

        foreach ($view->variants as $variant) {
            foreach ($variant->central->options as $option) {
                /** @var AttributeOption $option */
                $groups[$option->attribute_id][$option->id] = ['id' => $option->id, 'name' => (string) $option->name, 'swatch' => $option->swatch];
            }
        }

        if ($groups === []) {
            return [];
        }

        $names = Attribute::query()->whereIn('id', array_keys($groups))->orderBy('sort_order')->get()->keyBy('id');
        $attributes = [];

        foreach ($groups as $attributeId => $options) {
            $options = array_values($options);
            $attributes[] = [
                'id' => (int) $attributeId,
                'name' => (string) ($names->get($attributeId)->name ?? ''),
                'swatch' => collect($options)->every(static fn (array $option): bool => is_string($option['swatch']) && $option['swatch'] !== ''),
                'options' => $options,
            ];
        }

        return $attributes;
    }

    /**
     * @return array{label: string, min_date: string, max_date: string, company: string|null, cutoff_minutes: int|null, location: string|null}|null
     */
    private function delivery(int $countryId, int $weightGrams): ?array
    {
        $settings = $this->settings->get();

        if (! $settings->showEstimateOnProduct) {
            return null;
        }

        $estimate = $this->estimates->estimateFor($countryId);
        $format = static fn (CarbonImmutable $date): string => $date->locale(app()->getLocale())->translatedFormat('D j M');
        $label = $estimate->minDate->isSameDay($estimate->maxDate) ? $format($estimate->minDate) : $format($estimate->minDate).' – '.$format($estimate->maxDate);
        $cutoff = null;

        if ($settings->cutoffTime !== null && preg_match('/^(\d{1,2}):(\d{2})/', $settings->cutoffTime, $match) === 1) {
            $at = CarbonImmutable::now()->setTime((int) $match[1], (int) $match[2]);
            $cutoff = $at->isFuture() ? (int) CarbonImmutable::now()->diffInMinutes($at) : null;
        }

        // Cost row of the delivery sheet: the shipping module's quote for this product alone;
        // null (destination not served / no band) = "calculated at checkout".
        $quote = $this->shipping->quote(ShippingQuoteRequest::forWeight($countryId, $weightGrams));

        return [
            'cost' => $quote->available ? ['free' => $quote->amount->isZero(), 'label' => $this->context->formatMoney($quote->amount)] : null,
            'label' => $label,
            'min_date' => $estimate->minDate->toDateString(),
            'max_date' => $estimate->maxDate->toDateString(),
            'company' => $estimate->companyName,
            'cutoff_minutes' => $cutoff,
            'location' => $this->context->country()?->name,
        ];
    }

    /**
     * @return array{average: float, count: int, distribution: array<int, int>}
     */
    private function reviews(int $id): array
    {
        if (! class_exists(ReviewSummaryReader::class)) {
            return ['average' => 0.0, 'count' => 0, 'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
        }

        return app(ReviewSummaryReader::class)->summary($id);
    }

    public function relatedPerPage(): int
    {
        return $this->context->theme()->family === ThemeFamily::Ecommet ? self::RELATED_ECOMMET : self::RELATED;
    }

    /**
     * One page of "You might also like" (See More / the product page's Recommended tab); null
     * when the product is not sold in the shopping country.
     *
     * @return array{cards: list<ProductCardData>, more: bool, per_page: int}|null
     */
    public function relatedPage(int $id, int $page): ?array
    {
        $product = $this->context->countryId() !== null ? $this->repository->findActive($id) : null;

        if ($product === null) {
            return null;
        }

        $perPage = $this->relatedPerPage();
        $category = $this->categories->primaryFor($this->reader->view($product)->categoryIds);

        return [...$this->related($id, $category, ($page - 1) * $perPage, $perPage), 'per_page' => $perPage];
    }

    /**
     * The computed "#Best-Selling Item" tag (QA-DEC-006): the product ranks in the best-selling top 20
     * AND it really sold in this store (its own sold_count > 0) or carries a Best-selling badge in the
     * shopping country. In a small catalog the top 20 is every product, and the platform-wide count
     * of a central product says nothing about this store, so rank alone is not enough.
     */
    private function isBestSelling(int $productId, int $storeSoldCount): bool
    {
        $ranked = in_array($productId, array_map(static fn (IndexEntry $item): int => $item->id, $this->listing->rail(ListingKind::BestSelling, 20)), true);

        return $ranked && ($storeSoldCount > 0 || in_array($productId, app(BadgeShelves::class)->bestSellingIds(), true));
    }

    /**
     * Elora and Souqify product pages: "Shoppers also viewed" / "Complete the Collection" (best sellers) and
     * "Recommended For You" (top rated, then newest), never repeating the product itself or a card of the rail above;
     * Souqify adds "Explore Products" (newest of the rest).
     *
     * @param  list<ProductCardData>  $related
     * @return array{also_viewed: list<ProductCardData>, recommended: list<ProductCardData>, explore: list<ProductCardData>}
     */
    private function extraRails(int $id, array $related): array
    {
        $souqify = $this->context->theme()->isSouqify();

        if (! $souqify && ! $this->context->theme()->isElora()) {
            return ['also_viewed' => [], 'recommended' => [], 'explore' => []];
        }

        $taken = [$id, ...array_map(static fn (ProductCardData $card): int => $card->id, $related)];
        $viewed = $this->listing->rail(ListingKind::BestSelling, self::RELATED, null, $taken);
        $taken = [...$taken, ...array_map(static fn (IndexEntry $entry): int => $entry->id, $viewed)];
        $picked = $this->listing->rail(ListingKind::TopRated, self::RELATED, null, $taken);
        $taken = [...$taken, ...array_map(static fn (IndexEntry $entry): int => $entry->id, $picked)];

        if (count($picked) < self::RELATED) {
            $picked = [...$picked, ...$this->listing->rail(ListingKind::NewIn, self::RELATED - count($picked), null, $taken)];
        }

        $taken = [...$taken, ...array_map(static fn (IndexEntry $entry): int => $entry->id, $picked)];
        $explore = $souqify ? $this->listing->rail(ListingKind::NewIn, self::RELATED, null, $taken) : [];

        return ['also_viewed' => $this->cards->make($viewed), 'recommended' => $this->cards->make($picked), 'explore' => $this->cards->make($explore)];
    }

    /**
     * Same-category products first, then the newest others.
     *
     * @return array{cards: list<ProductCardData>, more: bool}
     */
    private function related(int $id, ?Category $category, int $offset, int $limit): array
    {
        $wanted = $offset + $limit + 1;
        $entries = $category !== null ? $this->listing->rail(ListingKind::Category, $wanted, $category, [$id]) : [];

        if (count($entries) < $wanted) {
            $taken = [$id, ...array_map(static fn (IndexEntry $entry): int => $entry->id, $entries)];
            $entries = [...$entries, ...$this->listing->rail(ListingKind::NewIn, $wanted - count($entries), null, $taken)];
        }

        return ['cards' => $this->cards->make(array_slice($entries, $offset, $limit)), 'more' => count($entries) > $offset + $limit];
    }
}
