<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Stock filter of the vendor product lists and the inventory page (Figma 12:12968 /
 * 12:17880). Only rows that track stock (stock not null) are low / out of stock:
 *   in_stock     stock is null (not tracked) or stock > 0
 *   low_stock    manage_stock on and 0 < stock ≤ threshold, threshold = min_stock when > 0, else the store
 *                setting "low_stock_threshold" (same rule as StockAlertService)
 *   out_of_stock stock ≤ 0
 */
enum StockFilter: string
{
    use HasEnumHelpers;

    case InStock = 'in_stock';
    case LowStock = 'low_stock';
    case OutOfStock = 'out_of_stock';
}
