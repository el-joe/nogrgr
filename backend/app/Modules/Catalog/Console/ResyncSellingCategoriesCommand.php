<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * One-off repair of decision #222 (amended 2026-12-14): stores whose selling categories (any
 * level) hold no products because the gained-category sync was skipped or never ran get those
 * categories' products, as the sync would have added them. Categories the store already holds
 * any product of are left alone, rejected products never return; re-running adds nothing.
 * Stores on an "All categories" plan are skipped (their list follows the plan, #201).
 */
class ResyncSellingCategoriesCommand extends Command
{
    protected $signature = 'catalog:resync-selling-categories
        {--tenant=* : Store id or slug (default: every active store)}
        {--dry-run : Show what would be added; write nothing}';

    protected $description = 'Add the products of selling categories that never reached their store';

    public function handle(InitialCatalogSyncService $sync, StoreCategoryQuota $quota): int
    {
        $keys = array_values(array_filter(array_map('strval', (array) $this->option('tenant')), static fn (string $key): bool => $key !== ''));
        $dryRun = (bool) $this->option('dry-run');

        $query = Tenant::query()->where('status', TenantStatus::Active->value)->orderBy('id')
            ->when($keys !== [], static fn (Builder $query) => $query->where(static fn (Builder $match) => $match
                ->whereIn('slug', $keys)
                ->orWhereIn('id', array_map('intval', array_filter($keys, 'ctype_digit')))));

        if (! $query->exists()) {
            $this->components->error('No active store matches.');

            return self::FAILURE;
        }

        $rows = [];
        $failed = 0;

        $query->each(function (Tenant $tenant) use ($sync, $quota, $dryRun, &$rows, &$failed): void {
            if ($quota->includesAll($tenant)) {
                $rows[] = [$tenant->id, $tenant->slug, '-', 'skipped: All categories plan'];

                return;
            }

            try {
                $result = $sync->syncMissingCategories($tenant, $dryRun);
                $rows[] = [$tenant->id, $tenant->slug, $result['categories'] === [] ? '-' : implode(',', $result['categories']), ($dryRun ? '~' : '+').$result['imported']];
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
                $this->components->warn("Store {$tenant->id} ({$tenant->slug}): {$exception->getMessage()}");
            }
        });

        $this->table(['Store', 'Slug', 'Missing categories', $dryRun ? 'Would add' : 'Added'], $rows);
        $this->components->info($dryRun ? 'Dry run: nothing was written.' : 'Selling categories resynced; the storefront index updates on the index queue.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
