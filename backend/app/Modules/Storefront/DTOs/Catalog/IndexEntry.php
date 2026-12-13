<?php

namespace App\Modules\Storefront\DTOs\Catalog;

use App\Shared\Media\AssetUrl;

/**
 * One sellable store product in the storefront index of a (store, country, locale):
 * everything the cards, listings, filters, search and sitemap need, already priced for
 * the country (USD minor units; display conversion happens at render time).
 *
 *   price    = cheapest variant after the live flash sale (what the shopper pays)
 *   regular  = the same before the flash sale
 *   compare  = struck-through price (regular when on flash, else the central list price)
 */
final readonly class IndexEntry
{
    /**
     * @param  list<int>  $categoryIds
     * @param  list<int>  $badgeIds  the product's badges in the shopping country (decision #173)
     * @param  list<array{id: int, icon: string|null, text: string}>  $labels  the product's labels as shown in this country and locale (decision #175)
     * @param  array<int, int>  $badgePositions  badge id => position in the platform's list of that badge (inherited placements only)
     * @param  array<int, list<string>>  $options  attribute id => option names (variation filters)
     * @param  array{key?: string, percentage: float, starts_at: string, ends_at: string}|null  $flash
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $sku,
        public ?string $image,
        public ?string $image2,
        public int $price,
        public int $regular,
        public ?int $compare,
        public ?array $flash,
        public bool $inStock,
        public bool $hasVariants,
        public array $categoryIds,
        public array $badgeIds,
        public array $options,
        public bool $featured,
        public int $soldCount,
        public float $rating,
        public int $reviewCount,
        public int $createdAt,
        public int $updatedAt,
        public int $sortOrder,
        public ?int $stockLeft = null,
        public ?int $weightGrams = null,
        public ?string $summary = null,
        public array $badgePositions = [],
        public array $labels = [],
    ) {}

    /**
     * Discount of the price over the compare price, in whole percent (null without one).
     */
    public function discount(): ?int
    {
        return self::discountOf($this->price, $this->compare);
    }

    /**
     * Discount of a price over a compare price, in whole percent (null without one); also stored
     * in the product index so listings filter and sort on it in SQL.
     */
    public static function discountOf(int $price, ?int $compare): ?int
    {
        if ($compare === null || $compare <= $price || $compare === 0) {
            return null;
        }

        $percent = (int) round(($compare - $price) / $compare * 100);

        return $percent > 0 ? $percent : null;
    }

    /**
     * Plain array for the cache (cache stores only unserialize plain data).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    /**
     * Host-independent array for the shared cache (decision #192): store asset URLs are kept
     * root-relative, so the request that warmed the cache never decides the host others see.
     *
     * @return array<string, mixed>
     */
    public function toCache(): array
    {
        return ['image' => AssetUrl::portable($this->image), 'image2' => AssetUrl::portable($this->image2)] + $this->toArray();
    }

    /**
     * Entry read from the shared cache, image URLs made absolute for `$origin` (the current
     * request's scheme + host + port).
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromCache(array $data, string $origin): self
    {
        $data['image'] = AssetUrl::absolute(isset($data['image']) ? (string) $data['image'] : null, $origin);
        $data['image2'] = AssetUrl::absolute(isset($data['image2']) ? (string) $data['image2'] : null, $origin);

        return self::fromArray($data);
    }

    public function searchText(): string
    {
        return mb_strtolower($this->name.' '.($this->sku ?? ''));
    }
}
