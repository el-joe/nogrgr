<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Catalog\Models\ProductOverride;
use App\Modules\Catalog\Models\StoreProduct;
use App\Shared\Money\Money;

/**
 * One store product as read by StoreCatalogReader: for imported products the CENTRAL row
 * merged with the store override (override wins per field); for own products the tenant row.
 */
final readonly class StoreProductView
{
    /**
     * @param  list<string>  $imageUrls
     * @param  list<int>  $categoryIds
     * @param  list<int>  $badgeIds
     * @param  list<StoreVariantView>  $variants  active central variants (empty for own products / simple products)
     * @param  list<array{type: string, url: string, poster: string|null}>  $media  whole gallery in order: images + videos (#114)
     * @param  list<string>  $cardImageUrls  same order as $imageUrls, the 600 px `card` copies (product cards / rails)
     * @param  list<string>  $thumbImageUrls  same order as $imageUrls, the 240 px `thumb` copies (panel lists)
     * @param  list<ProductLabel>  $labels  the platform's active labels of the central product, in label order (decision #175)
     */
    public function __construct(
        public StoreProduct $product,
        public ?Product $central,
        public ?ProductOverride $override,
        public string $name,
        public ?string $summary,
        public ?string $description,
        public ?string $sku,
        public array $imageUrls,
        public int $stock,
        public int $weightGrams,
        public bool $weightOverridden,
        public array $categoryIds,
        public array $badgeIds,
        public array $variants,
        public bool $available,
        public array $media = [],
        public array $cardImageUrls = [],
        public array $thumbImageUrls = [],
        public array $labels = [],
    ) {}

    /**
     * Central label ids the store hides on this product.
     *
     * @return list<int>
     */
    public function hiddenLabelIds(): array
    {
        return array_values(array_map('intval', $this->product->hidden_label_ids ?? []));
    }

    /**
     * Labels the store shows: the platform's, minus the ones the store hid (override row, nothing copied).
     *
     * @return list<ProductLabel>
     */
    public function visibleLabels(): array
    {
        $hidden = array_flip($this->hiddenLabelIds());

        return array_values(array_filter($this->labels, static fn (ProductLabel $label): bool => ! isset($hidden[$label->id])));
    }

    /**
     * Gallery videos only.
     *
     * @return list<array{type: string, url: string, poster: string|null}>
     */
    public function videos(): array
    {
        return array_values(array_filter($this->media, static fn (array $item): bool => $item['type'] === 'video'));
    }

    public function id(): int
    {
        return $this->product->id;
    }

    public function isOwn(): bool
    {
        return $this->product->isOwn();
    }

    /**
     * Main file of the primary image (product page / gallery).
     */
    public function primaryImageUrl(): ?string
    {
        return $this->imageUrls[0] ?? null;
    }

    /**
     * 600 px copy of the image at `$index` for product cards and rails (falls back to
     * the main file when no sized copy is known).
     */
    public function cardImageUrl(int $index = 0): ?string
    {
        return $this->cardImageUrls[$index] ?? $this->imageUrls[$index] ?? null;
    }

    /**
     * 240 px copy of the primary image for panel lists / DataTables.
     */
    public function thumbImageUrl(): ?string
    {
        return $this->thumbImageUrls[0] ?? $this->imageUrls[0] ?? null;
    }

    /**
     * A translatable field of the store's override in the current locale only ('' / null =
     * not overridden in this language → the caller shows the central value). Approved edit
     * requests and AI translation runs each write only the languages they handled.
     */
    public function overrideText(string $field): ?string
    {
        $value = $this->override !== null ? (string) $this->override->getTranslation($field, app()->getLocale(), false) : '';

        return $value !== '' ? $value : null;
    }

    public function costBasis(): ?Money
    {
        return $this->central?->costBasis();
    }

    public function variant(int $centralVariantId): ?StoreVariantView
    {
        foreach ($this->variants as $variant) {
            if ($variant->id() === $centralVariantId) {
                return $variant;
            }
        }

        return null;
    }
}
