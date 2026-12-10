<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Shared\DTOs\BaseDTO;

/**
 * "Request category change" from Vendor › Categories (VEN-017, BA §3.2): central top-level
 * categories to add to / remove from the store's selling_category_ids (admin approval).
 */
final class CategoryChangeData extends BaseDTO
{
    /**
     * @param  list<int>  $add
     * @param  list<int>  $remove
     */
    public function __construct(
        public readonly array $add,
        public readonly ?string $reason = null,
        public readonly ?string $submittedBy = null,
        public readonly array $remove = [],
    ) {}
}
