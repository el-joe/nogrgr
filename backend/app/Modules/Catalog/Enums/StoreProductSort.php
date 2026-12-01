<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Sort of the vendor product lists (store_products columns only; central names / prices
 * live on the central connection and are not sortable in SQL here).
 */
enum StoreProductSort: string
{
    use HasEnumHelpers;

    case Manual = 'manual';
    case Newest = 'newest';
    case Oldest = 'oldest';
    case BestSelling = 'best_selling';
    case StockLow = 'stock_low';
}
