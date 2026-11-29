<?php

namespace App\Modules\Storefront\DTOs\Catalog;

/**
 * One rail of the offers hub: a live flash sale (with its countdown strip) or the other
 * discounted products, the banner shown above it and the "view all" listing URL.
 */
final readonly class OfferSection
{
    /**
     * @param  list<ProductCardData>  $cards
     * @param  array{label: string, endsAt: string, tone: string}|null  $strip
     * @param  array{image: string, mobile: string|null, url: string|null, alt: string, width: int|null, height: int|null}|null  $banner
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $url,
        public array $cards,
        public ?array $strip = null,
        public ?array $banner = null,
    ) {}
}
