<?php

namespace App\Modules\Commerce\DTOs\Promotions;

use App\Shared\DTOs\BaseDTO;

/**
 * What the vendor flash-sale form holds while it is being filled: the discount %, the
 * picked products and the sale's countries (none = every selling country).
 */
final class FlashSaleShareCheckData extends BaseDTO
{
    /**
     * @param  list<ProductRef>  $products
     * @param  list<int>  $countryIds
     */
    public function __construct(
        public readonly float $percentage,
        public readonly array $products = [],
        public readonly array $countryIds = [],
    ) {}
}
