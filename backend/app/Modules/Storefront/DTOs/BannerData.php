<?php

namespace App\Modules\Storefront\DTOs;

use App\Modules\Storefront\Enums\BannerPlacement;
use App\Shared\Media\BannerSize;

/**
 * One storefront banner from BannerCatalog (central ⊕ store, decision #65 b), texts in the
 * requested locale. `source` = 'central' | 'vendor'.
 */
final readonly class BannerData
{
    public function __construct(
        public int $id,
        public string $source,
        public string $placement,
        public ?string $title,
        public ?string $subtitle,
        public string $imageUrl,
        public ?string $mobileImageUrl,
        public ?string $url,
        public ?string $ctaLabel,
        public ?string $alt,
        public ?int $width,
        public ?int $height,
        public int $sortOrder,
        public bool $hidden = false,
        public ?int $mobileWidth = null,
        public ?int $mobileHeight = null,
    ) {}

    /**
     * The placement's standard size (decision #214); null for an unknown placement.
     */
    public function standard(): ?BannerSize
    {
        return BannerPlacement::tryFrom($this->placement)?->size();
    }

    /**
     * Whether the stored desktop / phone image has the standard shape of `$size` (default:
     * its own placement): only then is it shown edge to edge (cover); other art is shown
     * whole over a blurred copy of itself.
     */
    public function fits(string $device, ?BannerSize $size = null): bool
    {
        $size ??= $this->standard();

        if ($size === null) {
            return false;
        }

        return $device === 'phone'
            ? $this->mobileImageUrl !== null && $size->matches($this->mobileWidth, $this->mobileHeight, 'phone')
            : $size->matches($this->width, $this->height, 'desktop');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'placement' => $this->placement,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'image_url' => $this->imageUrl,
            'mobile_image_url' => $this->mobileImageUrl,
            'url' => $this->url,
            'cta_label' => $this->ctaLabel,
            'alt' => $this->alt,
            'width' => $this->width,
            'height' => $this->height,
            'mobile_width' => $this->mobileWidth,
            'mobile_height' => $this->mobileHeight,
        ];
    }
}
