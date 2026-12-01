<?php

namespace App\Modules\Platform\DTOs\Dashboard;

use App\Shared\DTOs\BaseDTO;

/**
 * Vendor dashboard hero (Figma 12:11267, section 1): "Your store is full of products" copy
 * with the active product count, the "Store Power" ring (setup progress %) and the four
 * health chips — Domain ready · Payment · Inventory ("2 low") · Profit (paid orders of the
 * performance period, null without analytics.view).
 */
final class StoreHealthData extends BaseDTO
{
    public function __construct(
        public readonly int $storePower,
        public readonly int $activeProducts,
        public readonly int $totalProducts,
        public readonly int $lowStock,
        public readonly bool $domainReady,
        public readonly bool $paymentReady,
        public readonly ?string $profit,
        public readonly ?string $productsUrl,
        public readonly ?string $inventoryUrl,
        public readonly ?string $domainUrl,
        public readonly ?string $paymentUrl,
    ) {}

    /**
     * Inventory chip tone: warning while own products run low.
     */
    public function inventoryHealthy(): bool
    {
        return $this->lowStock === 0;
    }
}
