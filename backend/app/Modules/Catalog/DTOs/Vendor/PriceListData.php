<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Shared\DTOs\BaseDTO;

/**
 * Price list modal save (VEN-010a, decision #206): the rows the vendor changed,
 * variantKey ("product" | central variant id) => country key (id | "default") => rule.
 */
final class PriceListData extends BaseDTO
{
    /**
     * @param  array<string, array<string, array{profit_type: string, profit_value: float|int|string}>>  $pricing
     */
    public function __construct(
        public readonly array $pricing = [],
    ) {}
}
