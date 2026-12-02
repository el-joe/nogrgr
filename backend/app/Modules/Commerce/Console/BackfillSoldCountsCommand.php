<?php

namespace App\Modules\Commerce\Console;

use App\Modules\Commerce\Repositories\Contracts\OrderRepositoryContract;
use App\Modules\Commerce\Services\Orders\SoldCountService;
use App\Modules\Commerce\Support\TenantRunner;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Backfill of decision #190: brings `store_products.sold_count` and central `products.sold_count`
 * in line with every existing order of every store (or the --tenant ids). Only orders whose
 * counted state differs from their status are touched, through the same idempotent
 * SoldCountService as the live listener, so the command can run any number of times.
 * Old-system orders (`totals.legacy`) are only marked: their units are in the imported counts.
 */
class BackfillSoldCountsCommand extends Command
{
    protected $signature = 'orders:backfill-sold-counts
        {--tenant=* : Only these store ids}
        {--dry-run : Count the orders that would change, write nothing}';

    protected $description = 'Count the units of existing orders into the store and central sold counts (idempotent)';

    public function handle(TenantRunner $runner): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('tenant'))));
        $tenants = Tenant::query()->when($ids !== [], static fn ($query) => $query->whereKey($ids))->orderBy('id')->pluck('id');
        $rows = [];

        foreach ($tenants as $tenantId) {
            $rows[] = $runner->run((int) $tenantId, function () use ($tenantId): array {
                $orders = app(OrderRepositoryContract::class);
                $service = app(SoldCountService::class);
                $added = $removed = $marked = 0;

                foreach ($orders->salesCountDrift() as $order) {
                    $sale = $order->status->countsAsSale();

                    if ($this->option('dry-run')) {
                        ($order->totals['legacy'] ?? false) ? $marked++ : ($sale ? $added++ : $removed++);

                        continue;
                    }

                    if ($sale && ($order->totals['legacy'] ?? false) === true) {
                        $marked += $service->markCounted((int) $order->id) ? 1 : 0;
                    } elseif ($service->sync((int) $order->id, $order->status)) {
                        $sale ? $added++ : $removed++;
                    }
                }

                return [$tenantId, $added, $removed, $marked];
            });
        }

        $this->table(['store', 'orders counted', 'orders taken back', 'old-system orders marked'], $rows);

        return self::SUCCESS;
    }
}
