<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * One-time backfill of decision #205 for stores that existed before the initial catalog
 * sync: each store gets the offered central products published before its creation date
 * (its cut-off) as active selections, rejected products stay rejected, and New products
 * keeps only what was offered after the store opened. New stores are synced by the
 * provisioning pipeline; re-running is safe (the first cut-off is kept, only missing
 * products are added).
 */
class InitialCatalogSyncCommand extends Command
{
    protected $signature = 'catalog:initial-sync
        {tenant? : Store id or slug}
        {--all : Every active store}
        {--dry-run : Show what would be added; write nothing}';

    protected $description = 'Add the central catalog that existed when a store opened to its products and set its New products cut-off';

    public function handle(InitialCatalogSyncService $sync): int
    {
        $key = $this->argument('tenant');
        $all = (bool) $this->option('all');
        $dryRun = (bool) $this->option('dry-run');

        if (($key === null) === ! $all) {
            $this->components->error('Pass a store id / slug, or --all.');

            return self::INVALID;
        }

        $query = Tenant::query()->where('status', TenantStatus::Active->value)->orderBy('id')
            ->when($key !== null, static fn (Builder $query) => $query->where(static fn (Builder $match) => $match->where('slug', (string) $key)->when(ctype_digit((string) $key), static fn (Builder $id) => $id->orWhere('id', (int) $key))));

        if (! $query->exists()) {
            $this->components->error('No active store matches.');

            return self::FAILURE;
        }

        $rows = [];
        $failed = 0;

        $query->each(function (Tenant $tenant) use ($sync, $dryRun, &$rows, &$failed): void {
            try {
                $result = $sync->sync($tenant, $tenant->created_at, $dryRun);
                $rows[] = [
                    $tenant->id,
                    $tenant->slug,
                    $result->cutoff->toDateTimeString().($result->cutoffWasSet ? '' : ' (kept)'),
                    ($dryRun ? '~' : '+').$result->imported,
                    $result->rejectedKept,
                    $result->durationMs.' ms',
                ];
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
                $this->components->warn("Store {$tenant->id} ({$tenant->slug}): {$exception->getMessage()}");
            }
        });

        $this->table(['Store', 'Slug', 'Cut-off', $dryRun ? 'Would add' : 'Added', 'Rejected kept', 'Time'], $rows);
        $this->components->info($dryRun ? 'Dry run: nothing was written.' : 'Initial catalog sync finished.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
