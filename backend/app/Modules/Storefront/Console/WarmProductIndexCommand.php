<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Localization\Services\StoreCountries;
use App\Modules\Localization\Services\StoreLanguages;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Jobs\RebuildProductIndex;
use Illuminate\Console\Command;
use Throwable;

/**
 * Builds the storefront product index of every active store (or the given ids) for each
 * selling country and store language, so no shopper waits for a first build: after a
 * deploy that cleared the cache, and twice a day so idle stores keep a build to serve
 * (builds stay readable for ProductIndex::STALE_TTL). Queued on the long queue unless --sync.
 */
class WarmProductIndexCommand extends Command
{
    protected $signature = 'storefront:warm-index
        {--tenant=* : Only these store ids}
        {--sync : Build in this process instead of queueing (no queue worker needed)}';

    protected $description = 'Build the storefront product index of every store, country and language';

    public function handle(): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('tenant'))));
        $sync = (bool) $this->option('sync');
        $builds = 0;

        Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($sync, &$builds): void {
                try {
                    $builds += (int) $tenant->run(function () use ($tenant, $sync): int {
                        $count = 0;

                        foreach (app(StoreCountries::class)->available() as $country) {
                            foreach (app(StoreLanguages::class)->codes() as $locale) {
                                // A visitor from a selling country sees that country's products (visibility = shopping country).
                                $job = new RebuildProductIndex((int) $tenant->getTenantKey(), (int) $country->id, (int) $country->id, $locale);
                                $sync ? app()->call([$job, 'handle']) : dispatch($job);
                                $count++;
                            }
                        }

                        return $count;
                    });
                } catch (Throwable $exception) {
                    report($exception);
                    $this->components->warn("Store {$tenant->id}: {$exception->getMessage()}");
                }
            });

        $this->components->info(($sync ? 'Built' : 'Queued')." {$builds} product index build(s).");

        return self::SUCCESS;
    }
}
