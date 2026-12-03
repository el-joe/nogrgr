<?php

namespace App\Modules\Storefront\Database\Seeders;

use App\Modules\Catalog\DTOs\Vendor\OwnProductData;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Commerce\DTOs\Payments\StoreGatewaySettingsData;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Commerce\Services\Payments\StoreGatewaySettingsService;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Enums\SystemRole;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Models\PaymentGatewayConfig;
use App\Modules\Integrations\Repositories\Contracts\PaymentGatewayRepositoryContract;
use App\Modules\Inventory\Services\BranchService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Shipping\DTOs\FixedShippingCostData;
use App\Modules\Shipping\DTOs\ShippingRuleData;
use App\Modules\Shipping\Enums\ShippingRuleStatus;
use App\Modules\Shipping\Models\FixedShippingCost;
use App\Modules\Shipping\Models\ShippingRule;
use App\Modules\Shipping\Services\FixedShippingCostService;
use App\Modules\Shipping\Services\ProductFixedShippingSync;
use App\Modules\Shipping\Services\ShippingRuleService;
use App\Shared\Money\Money;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Local QA data on top of DemoStoreSeeder (never production): the team's standing QA
 * accounts, a few vendor-own products, the store's test-mode gateway and the central
 * shipping data the money checks need. Additive and idempotent: existing rows are never
 * changed, every account uses the model factories' default password.
 *
 *   central()            admin account, fixed shipping rates (USD per gram), a rule whose only
 *                        band stops at 5 kg (the "no band covers the weight" case, #139),
 *                        branch stock of demo products that have none
 *   forTenant()->run()   staff with the owner role, shopper + one saved address, own products,
 *                        the platform's storefront gateways switched on with the platform's
 *                        TEST keys copied as the store's own keys (decision #213)
 *
 *   php artisan storefront:qa-stores
 */
class QaStoreSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'qa-be-admin@example.test';

    public const STAFF_EMAIL = 'qa-be-order@example.test';

    public const SHOPPER_EMAIL = 'qa-be-shopper@example.test';

    /** Fixed shipping, USD per gram by country (only added where the country has no rate yet). */
    public const FIXED_RATES = ['SA' => '0.002000', 'EG' => '0.003500'];

    /** Country whose QA rule has one band up to CAPPED_MAX_GRAMS, so heavier carts cannot ship. */
    public const CAPPED_COUNTRY = 'AE';

    public const CAPPED_MAX_GRAMS = 5000;

    /** Units per demo product (or variant) in the default branch when it has no stock at all. */
    public const DEMO_STOCK = 40;

    /**
     * slug => [en, ar, price USD, weight g, stock, demo image, demo category]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: int, 4: int, 5: string, 6: string}>
     */
    private const OWN_PRODUCTS = [
        'qa-own-speaker' => ['Store-brand Mini Speaker', 'سماعة صغيرة من علامة المتجر', '25.00', 400, 30, 'speaker', 'electronics'],
        'qa-own-earbuds' => ['Store-brand Earbuds', 'سماعات أذن من علامة المتجر', '18.50', 60, 40, 'earbuds', 'electronics'],
        'qa-own-controller' => ['Store-brand Game Controller', 'يد تحكم من علامة المتجر', '32.00', 270, 20, 'game-controller', 'gaming'],
    ];

    private ?Tenant $tenant = null;

    public function forTenant(Tenant $tenant): static
    {
        $this->tenant = $tenant;

        return $this;
    }

    /**
     * Central rows shared by every QA store.
     */
    public function central(): void
    {
        $this->admin();
        $this->fixedRates();
        $this->cappedRule();
        $this->demoStock();
    }

    public function run(): void
    {
        $tenant = $this->tenant;

        if (! $tenant instanceof Tenant) {
            return;
        }

        $country = Country::query()->whereIn('id', $tenant->selling_country_ids ?? [])->orderByRaw('id = ? desc', [(int) $tenant->default_country_id])->first();

        $tenant->run(function () use ($country): void {
            $this->staff();
            $this->shopper($country);
            $this->ownProducts();
            $this->gateways();
        });

        $this->command?->info("QA accounts and own products ready in store {$tenant->slug}.");
    }

    /**
     * Precomputed fixed shipping maps of the whole catalog (the queued recompute also runs;
     * this makes the prices right without waiting for a worker).
     */
    public function syncFixedShipping(): int
    {
        return app(ProductFixedShippingSync::class)->sync();
    }

    private function admin(): void
    {
        $admin = Admin::query()->where('email', self::ADMIN_EMAIL)->first()
            ?? Admin::factory()->create(['name' => 'QA Admin', 'email' => self::ADMIN_EMAIL]);

        if (! $admin->hasRole(SystemRole::SuperAdmin->value)) {
            $admin->assignRole(SystemRole::SuperAdmin->value);
        }
    }

    private function fixedRates(): void
    {
        $service = app(FixedShippingCostService::class);

        foreach (self::FIXED_RATES as $iso2 => $rate) {
            $countryId = Country::query()->where('iso2', $iso2)->value('id');

            if ($countryId !== null && FixedShippingCost::query()->where('country_id', $countryId)->doesntExist()) {
                $service->create(new FixedShippingCostData((int) $countryId, $rate));
            }
        }
    }

    private function cappedRule(): void
    {
        $countryId = Country::query()->where('iso2', self::CAPPED_COUNTRY)->value('id');

        if ($countryId === null || ShippingRule::query()->whereHas('countries', static fn ($query) => $query->whereKey($countryId))->exists()) {
            return;
        }

        app(ShippingRuleService::class)->create(new ShippingRuleData(
            name: 'QA '.self::CAPPED_COUNTRY.' up to 5 kg (dev test data)',
            status: ShippingRuleStatus::Active,
            countryIds: [(int) $countryId],
            zones: [[
                'id' => null,
                'name' => 'All cities',
                'city_ids' => [],
                'bands' => [['name' => 'Up to 5 kg', 'min_weight_grams' => 0, 'max_weight_grams' => self::CAPPED_MAX_GRAMS, 'price' => Money::of(7)->minor]],
            ]],
        ));
    }

    /**
     * Branch stock of the demo catalog. DemoStoreSeeder only sets `products.stock`; the
     * first admin save of a product rewrites that total from its (empty) branch grid, which
     * turns the whole QA catalog out of stock. Only demo products without stock are topped up.
     */
    private function demoStock(): void
    {
        $branch = app(BranchService::class)->defaultOrCreate();

        if ($branch === null) {
            return;
        }

        $stock = app(StockService::class);

        foreach (Product::query()->where('slug', 'like', 'demo-%')->with('variants')->get() as $product) {
            $levels = $stock->levels($product);

            if (array_sum(array_map('array_sum', $levels)) > 0) {
                continue;
            }

            $variantIds = $product->variants->modelKeys();
            $stock->saveLevels($product, [$branch->id => array_fill_keys($variantIds === [] ? [0] : $variantIds, self::DEMO_STOCK)], $variantIds);
        }
    }

    private function staff(): void
    {
        $staff = VendorStaff::query()->where('email', self::STAFF_EMAIL)->first()
            ?? VendorStaff::factory()->create(['name' => 'QA Orders', 'email' => self::STAFF_EMAIL, 'status' => AccountStatus::Active, 'locale' => 'en']);

        if ($staff->email_verified_at === null) {
            $staff->markEmailAsVerified();
        }

        if (! $staff->hasRole(SystemRole::VENDOR_OWNER)) {
            $staff->assignRole(SystemRole::VENDOR_OWNER);
        }
    }

    private function shopper(?Country $country): void
    {
        $customer = Customer::query()->where('email', self::SHOPPER_EMAIL)->first()
            ?? Customer::factory()->create(['name' => 'QA Shopper', 'email' => self::SHOPPER_EMAIL]);

        if ($customer->email_verified_at === null) {
            $customer->forceFill(['email_verified_at' => now()])->save();
        }

        if ($country instanceof Country && CustomerAddress::query()->where('customer_id', $customer->id)->doesntExist()) {
            CustomerAddress::factory()->default()->create([
                'customer_id' => $customer->id,
                'full_name' => 'QA Shopper',
                'address_line_1' => '12 King Fahd Road',
                'city' => 'Riyadh',
                'country_id' => $country->id,
            ]);
        }
    }

    private function ownProducts(): void
    {
        $service = app(OwnProductService::class);

        foreach (self::OWN_PRODUCTS as $slug => [$en, $ar, $price, $weight, $stock, $image, $category]) {
            if (StoreProduct::query()->where('slug', $slug)->exists()) {
                continue;
            }

            $categoryId = Category::query()->where('slug', 'demo-'.$category)->value('id');
            $source = base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/product-'.$image.'.avif');

            $service->create(new OwnProductData(
                name: ['en' => $en, 'ar' => $ar],
                label: [],
                summary: ['en' => 'Sold and shipped by the store.', 'ar' => 'يباع ويشحن من المتجر.'],
                description: ['en' => 'A vendor-own product of the QA store: priced by the store, no fixed shipping.', 'ar' => 'منتج خاص بمتجر الاختبار: يسعّره المتجر وبدون شحن ثابت.'],
                sku: strtoupper($slug),
                slug: $slug,
                weightGrams: $weight,
                countryIds: null,
                categoryIds: $categoryId !== null ? [(int) $categoryId] : [],
                price: Money::of($price),
                salePrice: null,
                costPrice: null,
                stock: $stock,
                isActive: true,
                isFeatured: false,
                manageStock: true,
                isTaxable: false,
                images: is_file($source) ? [new UploadedFile($source, 'product-'.$image.'.avif', 'image/avif', null, true)] : [],
            ));
        }
    }

    /**
     * Every gateway the platform offers for storefront orders, on the store's OWN keys
     * (decision #213: the platform account no longer takes store orders). Local QA only:
     * the platform's vendor-payments credentials are copied as the store's own keys when
     * that config runs in test mode (Stripe keys must also be pk_test_ / sk_test_), then
     * the connection check runs. Never live keys. Cash on delivery is never a storefront
     * option (decision #33).
     */
    private function gateways(): void
    {
        $service = app(StoreGatewaySettingsService::class);
        $central = app(PaymentGatewayRepositoryContract::class);

        foreach ($service->list() as $item) {
            if ($item->row->exists && $item->row->use_own && $item->ready) {
                continue;
            }

            $gateway = $central->findByCode($item->code);
            $config = $gateway !== null ? $central->configFor($gateway, StorefrontGatewayService::PURPOSE) : null;

            if ($config === null || $config->mode !== GatewayMode::Test || ! self::isTestCredentials($item->code, $config)) {
                continue;
            }

            $credentials = [];

            foreach ($item->code->credentialFields() as $field) {
                $credentials[$field->key] = (string) $config->credential($field->key);
            }

            $service->update($item->code, new StoreGatewaySettingsData(isActive: true, isHidden: false, useOwn: true, mode: GatewayMode::Test, credentials: array_filter($credentials)));
            $service->test($item->code);
        }
    }

    private static function isTestCredentials(PaymentGatewayCode $code, PaymentGatewayConfig $config): bool
    {
        return $code !== PaymentGatewayCode::Stripe
            || (str_starts_with((string) $config->credential('secret_key'), 'sk_test_') && str_starts_with((string) $config->credential('publishable_key'), 'pk_test_'));
    }
}
