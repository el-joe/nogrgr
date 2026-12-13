<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Support\ProductIndexQueue;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every minute: re-prices the products whose flash sale just started or ended (their row's
 * `flash_boundary_at` passed), so a sale that starts shows within a minute and the best of
 * overlapping sales takes over. A sale that ends is already hidden at read time.
 */
class ReindexFlashBoundariesCommand extends Command
{
    protected $signature = 'storefront:reindex-flash';

    protected $description = 'Reindex storefront products at flash sale start / end';

    public function handle(): int
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        // shortcut: one indexed query per active store per minute; with thousands of stores keep a central "next boundary per store" list instead.
        Tenant::query()->where('status', TenantStatus::Active->value)->orderBy('id')->each(static function (Tenant $tenant) use ($now): void {
            try {
                $tenant->run(static fn () => ProductIndexQueue::dispatch((int) $tenant->getTenantKey(), app(ProductIndexRepositoryContract::class)->dueFlashIds($now)));
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return self::SUCCESS;
    }
}
