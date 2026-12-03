<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Shared\Money\Money;

/**
 * One table of the price list modal (decision #206): the product ("product") or one central
 * variant (its id), with its own cost price and its country rows + the default row.
 */
final readonly class PriceListSection
{
    /**
     * @param  list<PriceListRow>  $rows  the selling countries, then the default (fallback) row
     */
    public function __construct(
        public string $key,
        public bool $isVariant,
        public string $label,
        public ?string $sku,
        public ?string $imageUrl,
        public Money $cost,
        public int $weightGrams,
        public array $rows,
    ) {}

    /**
     * @return array{key: string, cost: string, rows: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'cost' => $this->cost->format(),
            'rows' => array_map(static fn (PriceListRow $row): array => $row->toArray(), $this->rows),
        ];
    }
}
