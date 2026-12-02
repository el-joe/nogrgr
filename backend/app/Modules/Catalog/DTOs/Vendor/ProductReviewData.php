<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Shared\DTOs\BaseDTO;

/**
 * A reject / restore decision on new central products (decision #181).
 */
final class ProductReviewData extends BaseDTO
{
    /**
     * @param  list<int>  $centralIds  central `products.id`
     */
    public function __construct(
        public readonly array $centralIds,
        public readonly ?int $staffId = null,
    ) {}
}
