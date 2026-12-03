<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Commerce\DTOs\Promotions\PromotionFlashSale;
use App\Modules\Commerce\Services\Promotions\FlashSaleCatalog;
use App\Modules\Storefront\DTOs\BannerData;
use App\Modules\Storefront\DTOs\Catalog\OfferSection;
use App\Modules\Storefront\DTOs\Catalog\OffersPageData;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Services\Banners\BannerCatalog;
use App\Modules\Storefront\Services\StorefrontContext;
use Illuminate\Support\Collection;

/**
 * The offers hub (Souqify, Figma 283:23155 / m 1:77354) from the store's real promotions,
 * all through the merged central + store readers (decision #65):
 *  - one rail per live flash sale of the country (ending first), then "Special offers" for
 *    the other discounted products; a rail without sellable products is left out;
 *  - carousel = live home.hero + home.side banners; above each rail the sale's own banner,
 *    else the next home.promo banner.
 */
class OffersPageService
{
    private const RAIL = 12;

    /** Strip colours of the design (Mega, Season, Super), repeated for further sales. */
    private const TONES = ['violet', 'amber', 'navy'];

    public function __construct(
        private readonly FlashSaleCatalog $flashSales,
        private readonly ProductListing $listing,
        private readonly ProductCards $cards,
        private readonly BannerCatalog $banners,
        private readonly StorefrontContext $context,
    ) {}

    public function page(): OffersPageData
    {
        $promos = $this->live(BannerPlacement::HomePromo);
        $sections = [];

        foreach ($this->liveSales() as $sale) {
            $entries = $this->listing->inSale($sale->key(), self::RAIL);

            if ($entries === []) {
                continue;
            }

            $title = $sale->title !== '' ? $sale->title : __st('souqify.flash.title');
            $url = route('storefront.offers', ['flash_sale' => $sale->key()]);
            $sections[] = new OfferSection(
                id: str_replace(':', '-', $sale->key()),
                title: $title,
                url: $url,
                cards: $this->cards->make($entries),
                strip: ['label' => $title, 'endsAt' => $sale->endsAt->toIso8601String(), 'tone' => self::TONES[count($sections) % count(self::TONES)]],
                banner: $sale->bannerUrl !== null
                    ? ['image' => $sale->bannerUrl, 'mobile' => $sale->mobileBannerUrl, 'url' => $url, 'alt' => $title, 'width' => $sale->bannerWidth, 'height' => $sale->bannerHeight]
                    : $this->banner(array_shift($promos)),
            );
        }

        $others = $this->listing->clearance(self::RAIL);

        if ($others !== []) {
            $sections[] = new OfferSection(
                id: 'special',
                title: __st('souqify_offers.special'),
                url: route('storefront.offers', ['sale' => 1]),
                cards: $this->cards->make($others),
                banner: $this->banner(array_shift($promos)),
            );
        }

        $carousel = $sections === [] ? [] : [...$this->live(BannerPlacement::HomeHero), ...$this->live(BannerPlacement::HomeSide)];

        return new OffersPageData(array_map(fn (BannerData $banner): array => $this->banner($banner), $carousel), $sections);
    }

    /**
     * Title of a "view all" listing of one sale; null when that sale is not live here.
     */
    public function saleTitle(string $saleKey): ?string
    {
        $sale = $this->liveSales()->first(static fn (PromotionFlashSale $sale): bool => $sale->key() === $saleKey);

        return $sale !== null && $sale->title !== '' ? $sale->title : null;
    }

    /**
     * @return Collection<int, PromotionFlashSale>
     */
    private function liveSales(): Collection
    {
        $countryId = $this->context->countryId();

        if ($countryId === null) {
            return new Collection;
        }

        return $this->flashSales->all($countryId, liveOnly: true)
            ->filter(static fn (PromotionFlashSale $sale): bool => $sale->isLive())
            ->sortBy(static fn (PromotionFlashSale $sale): int => $sale->endsAt->getTimestamp())
            ->values();
    }

    /**
     * @return list<BannerData>
     */
    private function live(BannerPlacement $placement): array
    {
        return $this->banners->forPlacement($placement->value, $this->context->countryId(), app()->getLocale());
    }

    /**
     * @return ($banner is null ? null : array{image: string, mobile: string|null, url: string|null, alt: string, width: int|null, height: int|null})
     */
    private function banner(?BannerData $banner): ?array
    {
        return $banner === null ? null : [
            'image' => $banner->imageUrl,
            'mobile' => $banner->mobileImageUrl,
            'url' => $banner->url,
            'alt' => $banner->alt ?? $banner->title ?? '',
            'width' => $banner->width,
            'height' => $banner->height,
        ];
    }
}
