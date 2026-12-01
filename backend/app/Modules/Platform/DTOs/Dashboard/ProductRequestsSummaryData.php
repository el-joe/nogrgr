<?php

namespace App\Modules\Platform\DTOs\Dashboard;

use App\Shared\DTOs\BaseDTO;

/**
 * Vendor dashboard "Order a product" card (Figma 12:11267, section 9): the store's product
 * requests still in progress and the ones added to the catalog, with the request links.
 */
final class ProductRequestsSummaryData extends BaseDTO
{
    public function __construct(
        public readonly int $inProgress,
        public readonly int $added,
        public readonly int $total,
        public readonly string $listUrl,
        public readonly ?string $createUrl,
    ) {}
}
