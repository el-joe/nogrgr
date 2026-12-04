<?php

namespace App\Modules\Storefront\DTOs\Catalog;

use Closure;
use LogicException;

/**
 * One page of a listing plus the filter facets of the whole (unpaged) result. The facets are
 * built on first read of `$result->facets`: home rails and the cart picks never read them.
 *
 * @property-read array{price: list<array{value: string, label: string, count: int}>, price_bounds?: array{0: int, 1: int}|null, rating: list<array{value: int, count: int}>, options: list<array{id: int, name: string, values: list<array{value: string, count: int}>}>, categories: list<array{id: int, name: string, count: int}>, in_stock: int, out_of_stock: int, stars: array<int, int>, promo: array{sale: int, flash: int, featured: int}} $facets
 */
final class ListingResult
{
    /**
     * @param  list<ProductCardData>  $cards
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $facets
     */
    public function __construct(
        public readonly array $cards,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        private array|Closure $facets,
    ) {}

    public function __get(string $name): mixed
    {
        if ($name !== 'facets') {
            throw new LogicException('Undefined property: '.self::class.'::$'.$name);
        }

        return $this->facets instanceof Closure ? $this->facets = ($this->facets)() : $this->facets;
    }

    public function __isset(string $name): bool
    {
        return $name === 'facets';
    }

    public function hasMore(): bool
    {
        return $this->page * $this->perPage < $this->total;
    }

    public function isEmpty(): bool
    {
        return $this->total === 0;
    }
}
