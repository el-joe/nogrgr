<?php

namespace App\Modules\Commerce\Console;

use App\Modules\Commerce\Events\StorePaymentRequirementChecked;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Commerce\Support\TenantRunner;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Decisions #212 / #213: re-evaluates every store's own-key payment gateway (or the --tenant
 * ids) and fires StorePaymentRequirementChecked, so the central "own gateway" flag of
 * Admin › Vendors is current and launched stores whose checkout is closed get their vendor
 * alert (once). Read-only towards the gateways (no connection call); idempotent.
 */
class CheckStoreGatewaysCommand extends Command
{
    protected $signature = 'payments:check-store-gateways {--tenant=* : Only these store ids}';

    protected $description = 'Flag which stores take storefront payments with their own gateway keys (checkout open / closed)';

    public function handle(TenantRunner $runner): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('tenant'))));
        $tenants = Tenant::query()->whereNotNull('provisioned_at')->when($ids !== [], static fn ($query) => $query->whereKey($ids))->orderBy('id')->get(['id', 'name']);
        $rows = [];

        foreach ($tenants as $tenant) {
            $rows[] = $runner->run((int) $tenant->id, static function () use ($tenant): array {
                $own = app(StorefrontGatewayService::class)->ownOptions();
                StorePaymentRequirementChecked::dispatch((int) $tenant->id, $own !== []);

                return [$tenant->id, $tenant->name, $own !== [] ? 'open' : 'CLOSED', implode(', ', array_map(static fn ($option): string => $option->name.' ('.$option->mode->value.')', $own))];
            });
        }

        $this->table(['store', 'name', 'checkout', 'own gateways'], $rows);

        return self::SUCCESS;
    }
}
