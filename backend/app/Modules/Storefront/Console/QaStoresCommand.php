<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Billing\Enums\BillingTerm;
use App\Modules\Billing\Models\Plan;
use App\Modules\Identity\Database\Factories\VendorStaffFactory;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\DTOs\ProvisionTenantData;
use App\Modules\Platform\Enums\PlanAssignment;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\TenantProvisioningService;
use App\Modules\Storefront\Database\Seeders\DemoStoreSeeder;
use App\Modules\Storefront\Database\Seeders\QaStoreSeeder;
use App\Modules\Storefront\Models\Theme;
use Illuminate\Console\Command;

/**
 * Rebuilds the local QA stores (never production): each missing store goes through the
 * real provisioning path (TenantProvisioningService: database, migrations, permissions,
 * languages, static texts, owner, plan), then gets the demo catalog (DemoStoreSeeder) and
 * the QA accounts, own products, gateway and shipping data (QaStoreSeeder). Additive and
 * idempotent: an existing store is only topped up, nothing is dropped or overwritten.
 *
 *   php artisan storefront:qa-stores                 vendor (Ecommet), elora, souqify
 *   php artisan storefront:qa-stores --store=vendor  one of them
 */
class QaStoresCommand extends Command
{
    /**
     * slug => [store name, catalogue theme slug]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const STORES = [
        'vendor' => ['QA Vendor Store', 'ecommet'],
        'elora' => ['QA Elora Store', 'elora-1'],
        'souqify' => ['QA Souqify Store', 'souqify-1'],
    ];

    /** Shopping countries, the first one is the store default. */
    public const COUNTRIES = ['SA', 'EG', 'AE'];

    protected $signature = 'storefront:qa-stores {--store=* : Only these stores (vendor, elora, souqify)}';

    protected $description = 'Create / top up the local QA stores with demo data, QA accounts and shipping test data';

    public function handle(TenantProvisioningService $provisioning): int
    {
        if ($this->laravel->environment('production')) {
            $this->components->error('QA stores are never created on production.');

            return self::FAILURE;
        }

        $slugs = $this->option('store') ?: array_keys(self::STORES);
        $unknown = array_diff($slugs, array_keys(self::STORES));

        if ($unknown !== []) {
            $this->components->error('Unknown QA store: '.implode(', ', $unknown).'.');

            return self::FAILURE;
        }

        $qa = (new QaStoreSeeder)->setContainer($this->laravel)->setCommand($this);
        // Shipping data first: the demo seeder only adds a rule for countries that have none.
        $qa->central();
        $failed = false;

        foreach ($slugs as $slug) {
            $tenant = $this->store($provisioning, $slug);

            if ($tenant->status !== TenantStatus::Active) {
                $this->components->error("Store {$slug} is not active: ".($tenant->provisioning_error ?? $tenant->status->value));
                $failed = true;

                continue;
            }

            (new DemoStoreSeeder)->setContainer($this->laravel)->setCommand($this)->forTenant($tenant)->run();
            $qa->forTenant($tenant)->run();
        }

        $this->components->info('Fixed shipping maps written: '.$qa->syncFixedShipping().'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function store(TenantProvisioningService $provisioning, string $slug): Tenant
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if (! $tenant instanceof Tenant) {
            [$name, $theme] = self::STORES[$slug];
            $countryIds = $this->countryIds();

            $tenant = $provisioning->provision(new ProvisionTenantData(
                storeName: $name,
                slug: $slug,
                ownerName: 'QA Owner',
                ownerEmail: "qa-owner-{$slug}@example.test",
                ownerPasswordHash: (string) VendorStaffFactory::new()->make()->getAttributes()['password'],
                defaultCountryId: $countryIds[0] ?? null,
                sellingCountryIds: $countryIds,
                planId: Plan::query()->orderBy('id')->value('id'),
                term: BillingTerm::Monthly,
                planAssignment: PlanAssignment::ManualPaid,
                locale: 'en',
                themeId: Theme::query()->where('slug', $theme)->value('id'),
            ));
        }

        // Run here as well: the queued job is a no-op once the store is active.
        return $provisioning->run($tenant->refresh());
    }

    /**
     * @return list<int>
     */
    private function countryIds(): array
    {
        $ids = Country::query()->where('is_active', true)->whereIn('iso2', self::COUNTRIES)->pluck('id', 'iso2');

        return array_values(array_filter(array_map(static fn (string $iso2): ?int => isset($ids[$iso2]) ? (int) $ids[$iso2] : null, self::COUNTRIES)));
    }
}
