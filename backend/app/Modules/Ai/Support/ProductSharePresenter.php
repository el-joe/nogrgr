<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Modules\Catalog\DTOs\Vendor\StoreProductView;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Catalog\Support\DescriptionHtml;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Storefront\Services\Seo\StorefrontSeo;
use App\Modules\Storefront\Support\ShareLinks;
use App\Modules\Storefront\Support\StoreCanonicalUrl;
use App\Shared\Media\ImageVariant;
use Illuminate\Support\Str;
use Throwable;

/**
 * View data of the vendor Share modal (VEN-010d, approved design 348:13082, decision #218):
 * the product's storefront CANONICAL URL (#191 / #192) per store language, with and without
 * the `utm_source=vendor_share&utm_medium=share&utm_campaign=product_share` tags, the share
 * targets built by the storefront's ShareLinks (#211 — one source for share URLs), the
 * message (latest saved AI social caption of that language, else the product summary) and
 * whether the product can be shared at all (hidden / unavailable → disabled).
 */
class ProductSharePresenter
{
    public function __construct(
        private readonly StoreCatalogReader $reader,
        private readonly StoreProductPricingService $pricing,
        private readonly SocialPostService $social,
        private readonly ProductAiTranslationService $languages,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(StoreProduct $product): array
    {
        $view = $this->reader->view($this->reader->load($product));
        $languages = $this->languages->storeLanguages();
        $current = isset($languages[app()->getLocale()]) ? app()->getLocale() : (string) array_key_first($languages);
        $messages = [];

        foreach (array_keys($languages) as $locale) {
            $caption = $this->social->latestCaption($product, $locale);
            $messages[$locale] = ['text' => $caption ?? $this->summary($view), 'ai' => $caption !== null];
        }

        $url = $this->productUrl($product, $view);
        $cheapest = null;

        try {
            $cheapest = $view->isOwn() ? null : $this->pricing->cheapestRow($product);
        } catch (Throwable $exception) {
            report($exception);
        }

        $live = (bool) $product->is_active && $view->available;

        return [
            'name' => $view->name,
            'image' => $view->cardImageUrl() ?? $view->primaryImageUrl(),
            'price' => $view->isOwn() ? $this->pricing->ownPrice($product)->format() : $cheapest?->price->format(),
            'country' => $cheapest?->countryName,
            'domain' => (string) parse_url($url, PHP_URL_HOST),
            'live' => $live,
            'reason' => $live ? null : (string) __($view->available ? 'ai::actions.share.hidden' : 'ai::actions.share.unavailable'),
            'can_activate' => ! $product->is_active && $view->available && (bool) auth('vendor')->user()?->can('update', $product),
            'activate_url' => $product->isOwn() ? vendor_route('catalog.own-products.active', ['product' => $product->id]) : vendor_route('catalog.products.active', ['product' => $product->id]),
            'languages' => $languages,
            'locale' => $current,
            'messages' => $messages,
            'links' => $this->links($product, $current, true, $messages[$current]['text'] ?? null),
            'caption_unavailable' => AiActions::reason(AiAction::SocialCaption),
        ];
    }

    /**
     * The share link and every target for one storefront language, with or without the
     * vendor_share tags, carrying the (possibly edited) message — always built by ShareLinks.
     *
     * @return array{url: string, targets: array<string, string>}
     */
    public function links(StoreProduct $product, string $locale, bool $tracked, ?string $message): array
    {
        $view = $this->reader->view($this->reader->load($product));
        $link = ShareLinks::tracked($this->productUrl($product, $view), $locale, $tracked ? 'vendor_share' : null);
        $message = $message !== null && trim($message) !== '' ? Str::limit(trim($message), 1000, '') : $this->summary($view);

        return [
            'url' => $link,
            'targets' => ShareLinks::targets(static fn (): string => $link, $view->name, $message, $this->media($view->primaryImageUrl())),
        ];
    }

    /**
     * The product's canonical storefront URL (#191 / #192), host-independent.
     */
    private function productUrl(StoreProduct $product, StoreProductView $view): string
    {
        $tenant = tenant();
        $slug = $product->slug ?: ($view->central->slug ?? '');
        $slug = $slug !== '' ? $slug : (Str::slug($view->name) ?: 'p');
        $base = $tenant instanceof Tenant ? StoreSettingsService::storeUrl($tenant) : rtrim(url('/'), '/');

        return StoreCanonicalUrl::to($base.route('storefront.product', ['product' => $product->id, 'slug' => $slug], false));
    }

    private function summary(StoreProductView $view): string
    {
        $summary = trim(preg_replace('/\s+/u', ' ', DescriptionHtml::plain($view->summary ?: $view->description)) ?? '');

        return $summary !== '' ? Str::limit($summary, 280) : $view->name;
    }

    /**
     * Absolute image URL for Pinterest (the storefront's shareable JPEG when it can be built).
     */
    private function media(?string $image): ?string
    {
        if ($image === null) {
            return null;
        }

        try {
            return StorefrontSeo::canonicalAsset(ImageVariant::shareable($image));
        } catch (Throwable) {
            return $image;
        }
    }
}
