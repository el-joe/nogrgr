<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Services\Menus\StoreMenuService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Seeds the theme's default footer (columns, links, bottom bar) into Store design › Menus
 * for every active store that has not got it yet (idempotent: once per store). A store
 * this command has not reached gets it on its first storefront page or Menus visit.
 */
class SyncStoreMenusCommand extends Command
{
    protected $signature = 'storefront:sync-store-menus {--tenant=* : Only these store ids}';

    protected $description = 'Seed the theme footer menus of every store that has none yet';

    public function handle(StoreMenuService $menus): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('tenant'))));
        $seeded = 0;
        $stores = 0;

        Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($menus, &$seeded, &$stores): void {
                try {
                    $seeded += (int) $tenant->run(fn (): bool => $menus->ensureDefaults((string) $tenant->name));
                    $stores++;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->components->warn("Store {$tenant->id}: {$exception->getMessage()}");
                }
            });

        $this->components->info("Seeded the footer menus of {$seeded} of {$stores} store(s).");

        return self::SUCCESS;
    }
}
