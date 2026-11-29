<?php

namespace App\Modules\Storefront\DTOs\Catalog;

/**
 * The offers hub: banner carousel on top, then the sale rails. Empty = no offer to sell.
 */
final readonly class OffersPageData
{
    /**
     * @param  list<array{image: string, mobile: string|null, url: string|null, alt: string, width: int|null, height: int|null}>  $carousel
     * @param  list<OfferSection>  $sections
     */
    public function __construct(
        public array $carousel,
        public array $sections,
    ) {}

    public function isEmpty(): bool
    {
        return $this->sections === [];
    }

    /**
     * @return list<ProductCardData>
     */
    public function cards(): array
    {
        return array_merge([], ...array_map(static fn (OfferSection $section): array => $section->cards, $this->sections));
    }
}
