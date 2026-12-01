<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Shared\DTOs\BaseDTO;

/**
 * Inline inventory edit of one own product (VEN-016b): every field is optional, null =
 * unchanged; $variantStock = variant id => stock (products with variants).
 */
final class InventoryUpdateData extends BaseDTO
{
    /**
     * @param  array<int, int>  $variantStock
     */
    public function __construct(
        public readonly ?int $stock = null,
        public readonly array $variantStock = [],
        public readonly ?int $minStock = null,
        public readonly ?bool $manageStock = null,
    ) {}
}
