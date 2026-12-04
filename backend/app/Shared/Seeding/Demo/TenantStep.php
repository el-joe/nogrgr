<?php

namespace App\Shared\Seeding\Demo;

use App\Modules\Billing\Models\Plan;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Commerce\Enums\CouponType;
use App\Modules\Commerce\Models\StoreCoupon;
use App\Modules\Commerce\Models\StoreFlashSale;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\DTOs\ProvisionTenantData;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\TenantRepositoryContract;
use App\Modules\Platform\Services\TenantProvisioningService;
use App\Modules\Shipping\Models\ShippingRule;
use App\Modules\Shipping\Models\ShippingZone;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Models\StoreBanner;
use App\Modules\Storefront\Services\Banners\BannerImageStore;
use App\Modules\Storefront\Services\Pages\StorePageService;
use App\Shared\Media\BannerSize;
use App\Shared\Money\Money;
use App\Shared\Tenancy\CentralDomains;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Per demo store (decision #65: the store holds a selection of the central catalogue, never a
 * copy): provisions the store when missing, approves its categories, bulk-selects the offered
 * central products (InitialCatalogSyncService), adds store banners / coupon / flash sale /
 * pages / shipping, and sample customers with addresses, orders, reviews and favourites.
 * Safe to re-run: customers are keyed by e-mail, orders by the "DM" number prefix.
 */
final class TenantStep
{
    private const COUNTRIES = ['SA', 'AE', 'EG', 'KW', 'QA', 'BH', 'OM', 'JO', 'US', 'GB'];

    private const CUSTOMERS = 40;

    private const ORDERS = 120;

    /** @var list<array{0: string, 1: string}> */
    private const FIRST_NAMES = [['Sara', 'سارة'], ['Omar', 'عمر'], ['Lina', 'لينا'], ['Khalid', 'خالد'], ['Nour', 'نور'], ['Yusuf', 'يوسف'], ['Huda', 'هدى'], ['Faisal', 'فيصل'], ['Mariam', 'مريم'], ['Tariq', 'طارق'], ['Rania', 'رانيا'], ['Ahmed', 'أحمد']];

    /** @var list<array{0: string, 1: string}> */
    private const LAST_NAMES = [['Hassan', 'حسن'], ['Alharbi', 'الحربي'], ['Mansour', 'منصور'], ['Saleh', 'صالح'], ['Nasser', 'ناصر'], ['Khoury', 'خوري'], ['Barakat', 'بركات'], ['Qasim', 'قاسم']];

    private const CITIES = ['Riyadh', 'Jeddah', 'Dubai', 'Cairo', 'Kuwait City', 'Doha', 'Manama', 'Muscat', 'Amman', 'London'];

    public function __construct(private readonly DemoContext $ctx, private readonly CatalogStep $catalog) {}

    public function run(): void
    {
        foreach (array_values($this->ctx->tenantSlugs) as $index => $slug) {
            $tenant = $this->tenant($slug, $index);

            if (! $tenant instanceof Tenant) {
                $this->ctx->warn("Store {$slug} could not be provisioned, skipped.");

                continue;
            }

            $this->seedStore($tenant, $index);

            if ($index === 0 && $this->ctx->platformDemo) {
                app(TenantRepositoryContract::class)->markPlatformDemoStore($tenant);
            }
        }
    }

    private function tenant(string $slug, int $index): ?Tenant
    {
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant instanceof Tenant) {
            return $tenant;
        }

        $this->ctx->info("Provisioning demo store {$slug}...");
        $countries = Country::query()->where('is_active', true)->whereIn('iso2', self::COUNTRIES)->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $provisioning = app(TenantProvisioningService::class);
        $tenant = $provisioning->provision(new ProvisionTenantData(
            storeName: $index === 0 ? 'Nogrgr Demo' : 'Nogrgr Demo '.($index + 1),
            slug: $slug,
            ownerName: 'Demo Owner',
            ownerEmail: $slug.'@'.CentralDomains::primary(),
            ownerPassword: 'password',
            profitPercentBps: 2000,
            defaultCountryId: $countries[0] ?? null,
            sellingCountryIds: $countries,
            sellingCategoryIds: $this->approvedCategories($index),
            planId: Plan::query()->where('name->en', 'Growth')->value('id'),
            locale: 'en',
        ));
        $tenant = $provisioning->run($tenant);

        return $tenant->status === TenantStatus::Active ? $tenant : null;
    }

    /**
     * Store 1 sells every parent category, the next ones every second / third one (a visible selection).
     *
     * @return list<int>
     */
    private function approvedCategories(int $index): array
    {
        $parents = Category::query()->whereNull('parent_id')->where('external_source', CatalogStep::SOURCE)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($index === 0) {
            return $parents;
        }

        return array_values(array_filter($parents, static fn (int $id, int $position): bool => ($position + $index) % ($index + 1) === 0 || $position < 4, ARRAY_FILTER_USE_BOTH));
    }

    private function seedStore(Tenant $tenant, int $index): void
    {
        $this->ctx->info("Demo store {$tenant->slug} (#{$tenant->getTenantKey()})");
        $categories = $this->approvedCategories($index);
        $current = array_map('intval', (array) ($tenant->selling_category_ids ?? []));
        $merged = array_values(array_unique([...$current, ...$categories]));

        if ($merged !== $current) {
            $tenant->forceFill(['selling_category_ids' => $merged])->loadMissing('domains')->save();
        }

        $this->shipping($tenant);

        $this->ctx->start("  {$tenant->slug}: catalogue selection", 1);
        $result = app(InitialCatalogSyncService::class)->sync($tenant);
        $this->ctx->advance();
        $this->ctx->finish();
        $added = $result->imported;

        // A store whose catalogue cut-off is older than the demo products sees them as "new products":
        // approve the demo ones (what the vendor's Add all does) so the demo store sells them.
        $tenant->run(function () use ($tenant, &$added): void {
            $pending = app(StoreProductRepositoryContract::class)->undecidedCentral((int) $tenant->getTenantKey())
                ->where('products.external_source', CatalogStep::SOURCE)->pluck('products.id')->map(static fn (mixed $id): int => (int) $id)->all();

            foreach (array_chunk($pending, 1000) as $chunk) {
                $added += app(StoreCatalogService::class)->import($chunk);
            }
        });
        $this->ctx->stat($tenant->slug.' selected products', $added);

        $tenant->run(function () use ($tenant, $index): void {
            app(StorePageService::class)->ensureSystemPages((string) $tenant->name);
            $this->ctx->stat($tenant->slug.' selection total', DB::table('store_products')->count());
            DB::table('store_products')->whereIn('id', DB::table('store_products')->orderByRaw('crc32(id)')->limit(48)->pluck('id'))->update(['is_featured' => true]);
            $this->banners($index);
            $this->promotions($tenant, $index);
            $customers = $this->customers($tenant);
            $this->orders($tenant, $customers);
            $this->favorites($customers);
            $this->accountExtras($customers);
        });
    }

    private function shipping(Tenant $tenant): void
    {
        $countryIds = array_map('intval', (array) ($tenant->selling_country_ids ?? []));
        $missing = array_values(array_filter($countryIds, static fn (int $id): bool => ShippingRule::query()->whereHas('countries', static fn ($query) => $query->whereKey($id))->doesntExist()));

        if ($missing === []) {
            return;
        }

        $rule = ShippingRule::factory()->create(['name' => 'Demo standard shipping']);
        $rule->countries()->attach($missing);
        $zone = ShippingZone::query()->create(['shipping_rule_id' => $rule->id, 'name' => 'Demo all cities']);
        $zone->bands()->create(['name' => 'Up to 5 kg', 'min_weight_grams' => 0, 'max_weight_grams' => 5000, 'price' => Money::of(5)]);
        $zone->bands()->create(['name' => 'Heavy', 'min_weight_grams' => 5001, 'max_weight_grams' => 12000, 'price' => Money::of(15)]);
        $zone->bands()->create(['name' => 'Free', 'min_weight_grams' => 12001, 'max_weight_grams' => null, 'price' => Money::zero()]);
    }

    private function banners(int $index): void
    {
        $sets = [['hero-home-1', 'hero-home-2', 'hero-home-3'], ['hero-market-1', 'hero-market-2', 'hero-market-3']];
        $copy = [
            'hero-home-1' => ['Make your home yours', 'اجعل منزلك أجمل', 'home-furniture'], 'hero-home-2' => ['Kitchen upgrades', 'تحديثات المطبخ', 'kitchen-dining'], 'hero-home-3' => ['Cozy bedrooms', 'غرف نوم مريحة', 'bedding-bath'],
            'hero-market-1' => ['Fresh every day', 'طازج كل يوم', 'grocery'], 'hero-market-2' => ['Weekly savings', 'توفير أسبوعي', 'grocery'], 'hero-market-3' => ['Something for everyone', 'شيء للجميع', 'gifts-occasions'],
        ];
        $art = new BannerArt($this->ctx, $this->ctx->media);
        $sort = 20;

        foreach ($sets[$index % 2] as $key) {
            $name = 'demo-store-'.$key;
            $existing = StoreBanner::query()->where('image_path', BannerImageStore::DIRECTORY.'/'.$name.'.avif')->first();
            $stored = $art->store($key, BannerSize::Hero, BannerImageStore::DIRECTORY, $name);

            if ($existing instanceof StoreBanner) {
                if ($existing->mobile_image_path === null && $stored !== null && $stored['mobile_image_path'] !== null) {
                    $existing->forceFill($stored)->save();
                }

                continue;
            }

            if ($stored === null) {
                continue;
            }

            [$en, $ar, $category] = $copy[$key];
            StoreBanner::query()->create([
                'placement' => BannerPlacement::HomeHero, 'title' => ['en' => $en, 'ar' => $ar], 'subtitle' => null, 'cta_label' => ['en' => 'Shop now', 'ar' => 'تسوق الآن'], ...$stored,
                'link_url' => '/category/'.$category, 'sort_order' => $sort++, 'is_active' => true,
            ]);
        }
    }

    private function promotions(Tenant $tenant, int $index): void
    {
        if (! StoreCoupon::query()->where('code', 'STORE10')->exists()) {
            StoreCoupon::query()->create([
                'code' => 'STORE10', 'name' => 'Store welcome 10%', 'type' => CouponType::Percentage, 'percentage' => 10, 'min_spend_minor' => Money::of(40)->minor,
                'first_order_only' => false, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3), 'is_active' => true,
            ]);
        }

        $title = 'Store weekly deals';

        if (StoreFlashSale::query()->where('title->en', $title)->exists()) {
            return;
        }

        $flashKey = 'flash-'.(($index % 4) + 1);
        $banner = (new BannerArt($this->ctx, $this->ctx->media))->flash($flashKey, 'promotions/flash-sales', 'demo-store-'.$flashKey) ?? [];

        $sale = StoreFlashSale::query()->create([
            'title' => ['en' => $title, 'ar' => 'عروض المتجر الأسبوعية'], 'discount_percentage' => 15,
            'starts_at' => now()->subHours(3), 'ends_at' => now()->addDays(6), 'is_active' => true, ...$banner,
        ]);
        $ids = DB::table('store_products')->where('source', StoreProductSource::Central->value)->orderByRaw('crc32(concat(id, "fs"))')->limit(20)->pluck('central_product_id');
        DB::table('store_flash_sale_products')->insert($ids->map(static fn (mixed $id): array => ['store_flash_sale_id' => $sale->id, 'product_source' => StoreProductSource::Central->value, 'product_id' => (int) $id])->all());
    }

    /**
     * @return list<array{id: int, name: string, email: string, locale: string, country_id: int|null}>
     */
    private function customers(Tenant $tenant): array
    {
        $this->ctx->start("  {$tenant->slug}: customers", self::CUSTOMERS);
        $password = Hash::make('password');
        $countryIds = array_values(array_map('intval', (array) ($tenant->selling_country_ids ?? array_filter([$tenant->default_country_id]))));
        $now = now();
        $customers = [];

        for ($i = 1; $i <= self::CUSTOMERS; $i++) {
            $first = self::FIRST_NAMES[($i * 7) % count(self::FIRST_NAMES)];
            $last = self::LAST_NAMES[($i * 3) % count(self::LAST_NAMES)];
            $locale = $i % 5 < 2 ? 'ar' : 'en';
            $name = $locale === 'ar' ? "{$first[1]} {$last[1]}" : "{$first[0]} {$last[0]}";
            $email = 'demo.customer'.$i.'@example.com';
            $id = DB::table('customers')->where('email', $email)->value('id');
            $countryId = $countryIds !== [] ? $countryIds[$i % count($countryIds)] : null;

            if ($id === null) {
                $id = DB::table('customers')->insertGetId([
                    'name' => $name, 'email' => $email, 'password' => $password, 'status' => 'active', 'locale' => $locale,
                    'email_verified_at' => $now, 'created_at' => $now->copy()->subDays(100 - $i), 'updated_at' => $now,
                ]);

                if ($countryId !== null) {
                    DB::table('customer_addresses')->insert([
                        'customer_id' => $id, 'label' => 'Home', 'full_name' => $name, 'email' => $email, 'phone' => '5'.str_pad((string) (10000000 + $i * 7919 % 89999999), 8, '0'), 'phone_country' => 'SA',
                        'address_line_1' => (10 + $i).' Demo Street', 'city' => self::CITIES[$i % count(self::CITIES)], 'country_id' => $countryId, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $customers[] = ['id' => (int) $id, 'name' => $name, 'email' => $email, 'locale' => $locale, 'country_id' => $countryId];
            $this->ctx->advance();
        }

        $this->ctx->finish();
        $this->ctx->stat($tenant->slug.' customers', count($customers));

        return $customers;
    }

    /**
     * @param  list<array{id: int, name: string, email: string, locale: string, country_id: int|null}>  $customers
     */
    private function orders(Tenant $tenant, array $customers): void
    {
        if (DB::table('orders')->where('number', 'like', 'DM%')->exists()) {
            return;
        }

        $storeIds = DB::table('store_products')->where('source', StoreProductSource::Central->value)->pluck('id', 'central_product_id')->all();

        if ($storeIds === []) {
            return;
        }

        $pool = Product::query()->whereIn('id', array_keys($storeIds))->orderByDesc('sold_count')->limit(400)->get(['id', 'name', 'sku', 'base_price', 'sale_price', 'cost_price', 'weight_grams'])->all();

        if ($pool === []) {
            return;
        }

        $variants = [];

        foreach (DB::connection((new Product)->getConnectionName())->table('product_variants')->whereIn('product_id', array_map(static fn (Product $product): int => $product->id, $pool))->orderBy('position')->get(['id', 'product_id', 'sku', 'title', 'price']) as $variant) {
            $variants[$variant->product_id][] = $variant;
        }

        $bps = (int) $tenant->profit_percent_bps;
        $this->ctx->start("  {$tenant->slug}: orders and reviews", self::ORDERS);
        $reviews = 0;
        $tenantId = (int) $tenant->getTenantKey();

        for ($n = 1; $n <= self::ORDERS; $n++) {
            $hash = crc32("{$tenantId}-order-{$n}");
            $customer = $customers[$hash % count($customers)];
            [$status, $payment] = $this->orderState($hash % 100);
            $placed = now()->subDays(1 + $hash % 88)->subMinutes($hash % 1300);
            $lines = [];
            $subtotal = 0;
            $profit = 0;

            for ($l = 0; $l < 1 + $hash % 4; $l++) {
                $product = $pool[abs($hash >> ($l * 3)) % count($pool)];
                $quantity = 1 + (($hash >> ($l + 5)) % 3 === 0 ? 1 : 0);
                $options = $variants[$product->id] ?? [];
                $variant = $options !== [] ? $options[abs($hash >> ($l + 2)) % count($options)] : null;
                $cost = $variant !== null ? Money::ofMinor((int) $variant->price) : $product->costBasis();
                $price = $cost->add($cost->percentage($bps / 100));
                $lineTotal = $price->multiply($quantity);
                $lineProfit = $price->subtract($cost)->multiply($quantity);
                $subtotal += $lineTotal->minor;
                $profit += $lineProfit->minor;
                $lines[] = [$product, $quantity, $cost, $price, $lineTotal, $lineProfit, $variant];
            }

            $shipping = $subtotal >= Money::of(100)->minor ? 0 : Money::of(5)->minor;
            $grand = $subtotal + $shipping;
            $delivered = in_array($status, ['delivered', 'completed'], true);
            $orderId = DB::table('orders')->insertGetId([
                'uuid' => (string) Str::uuid(), 'number' => sprintf('DM%d-%06d', $tenantId, $n), 'checkout_group' => (string) Str::uuid(), 'kind' => 'catalog',
                'status' => $status, 'payment_status' => $payment, 'customer_id' => $customer['id'], 'customer_name' => $customer['name'], 'customer_email' => $customer['email'],
                'country_id' => $customer['country_id'], 'shipping_address' => json_encode(['full_name' => $customer['name'], 'address_line_1' => (10 + $n).' Demo Street', 'city' => self::CITIES[$n % count(self::CITIES)], 'country_id' => $customer['country_id']], JSON_UNESCAPED_UNICODE),
                'currency' => 'USD', 'items_grand_total' => $subtotal, 'display_subtotal' => $subtotal, 'flash_discount' => 0, 'tax' => 0, 'shipping_charge' => $shipping, 'coupon_discount' => 0,
                'grand_total' => $grand, 'platform_profit' => $grand - $profit, 'vendor_profit' => $profit,
                'totals' => json_encode(['subtotal' => $subtotal, 'shipping' => $shipping, 'grand_total' => $grand, 'currency' => 'USD']),
                'payment_gateway' => $payment === 'unpaid' ? null : 'stripe', 'payment_source' => $payment === 'unpaid' ? null : 'store', 'locale' => $customer['locale'],
                'tracking_number' => in_array($status, ['shipped', 'delivered', 'completed'], true) ? 'TRK'.str_pad((string) ($hash % 100000000), 9, '0', STR_PAD_LEFT) : null,
                'placed_at' => $placed, 'paid_at' => in_array($payment, ['paid', 'refunded'], true) ? $placed->copy()->addMinutes(5) : null,
                'shipped_at' => in_array($status, ['shipped', 'delivered', 'completed'], true) ? $placed->copy()->addDays(1) : null,
                'delivered_at' => $delivered ? $placed->copy()->addDays(4) : null,
                'cancelled_at' => $status === 'cancelled' ? $placed->copy()->addHour() : null,
                'created_at' => $placed, 'updated_at' => $placed,
            ]);

            foreach ($lines as $position => [$product, $quantity, $cost, $price, $lineTotal, $lineProfit, $variant]) {
                $itemId = DB::table('order_items')->insertGetId([
                    'order_id' => $orderId, 'line_key' => 'central:'.$product->id.':'.($variant->id ?? 0), 'store_product_id' => $storeIds[$product->id], 'product_source' => 'central', 'product_id' => $product->id,
                    'variant_key' => $variant->id ?? 0, 'variant_label' => $variant !== null ? (json_decode((string) $variant->title, true)['en'] ?? null) : null, 'name' => (string) $product->name, 'sku' => $variant->sku ?? $product->sku, 'image_url' => $this->orderImage((int) $product->id), 'quantity' => $quantity, 'cost' => $cost->minor, 'profit_amount' => $lineProfit->minor,
                    'price' => $price->minor, 'sub_total' => $lineTotal->minor, 'fixed_shipping' => 0, 'discount' => 0, 'tax' => 0, 'shipping_fee' => 0, 'grand_total' => $lineTotal->minor,
                    'weight_grams' => (int) $product->weight_grams, 'created_at' => $placed, 'updated_at' => $placed,
                ]);

                if ($delivered && crc32("{$tenantId}-review-{$n}-{$position}") % 100 < 55) {
                    $reviewHash = crc32("{$tenantId}-text-{$n}-{$position}");
                    $roll = $reviewHash % 100;
                    $rating = $roll < 58 ? 5 : ($roll < 84 ? 4 : ($roll < 95 ? 3 : 2));
                    $text = DemoText::review($rating, $reviewHash);
                    $parts = preg_split('/\s+/u', trim($customer['name'])) ?: [$customer['name']];
                    DB::table('product_reviews')->insert([
                        'store_product_id' => $storeIds[$product->id], 'customer_id' => $customer['id'], 'order_id' => $orderId, 'order_item_id' => $itemId, 'rating' => $rating,
                        'title' => $text['title'][$text['locale']], 'comment' => $text['comment'][$text['locale']], 'author_name' => count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $parts[0],
                        'locale' => $text['locale'], 'status' => 'approved', 'created_at' => $placed->copy()->addDays(6 + $reviewHash % 10), 'updated_at' => $placed->copy()->addDays(7),
                    ]);
                    $reviews++;
                }
            }

            $this->ctx->advance();
        }

        $this->ctx->finish();
        $this->ctx->stat($tenant->slug.' orders', self::ORDERS);
        $this->ctx->stat($tenant->slug.' reviews', $reviews);
    }

    /**
     * @return array{0: string, 1: string} order status, payment status
     */
    private function orderState(int $roll): array
    {
        return match (true) {
            $roll < 50 => ['delivered', 'paid'],
            $roll < 62 => ['completed', 'paid'],
            $roll < 72 => ['shipped', 'paid'],
            $roll < 80 => ['processing', 'paid'],
            $roll < 86 => ['paid', 'paid'],
            $roll < 91 => ['pending_payment', 'unpaid'],
            $roll < 96 => ['cancelled', 'unpaid'],
            default => ['refunded', 'refunded'],
        };
    }

    /**
     * @param  list<array{id: int, name: string, email: string, locale: string, country_id: int|null}>  $customers
     */
    private function favorites(array $customers): void
    {
        if (DB::table('customer_favorites')->exists()) {
            return;
        }

        $ids = DB::table('store_products')->orderBy('id')->limit(600)->pluck('id')->all();

        if ($ids === []) {
            return;
        }

        $rows = [];
        $now = now();

        foreach ($customers as $index => $customer) {
            for ($f = 0; $f < 3 + $index % 6; $f++) {
                $rows[$customer['id'].'-'.$ids[crc32("fav-{$index}-{$f}") % count($ids)]] = ['customer_id' => $customer['id'], 'store_product_id' => $ids[crc32("fav-{$index}-{$f}") % count($ids)], 'created_at' => $now];
            }
        }

        DB::table('customer_favorites')->insertOrIgnore(array_values($rows));
    }

    /**
     * Account menu demo data: browsing history for everyone, store credit for every 3rd customer,
     * a saved card (token reference only) for every 2nd.
     *
     * @param  list<array{id: int, name: string, email: string, locale: string, country_id: int|null}>  $customers
     */
    private function accountExtras(array $customers): void
    {
        $ids = DB::table('store_products')->orderBy('id')->limit(600)->pluck('id')->all();

        if ($ids === [] || DB::table('customer_browsing_history')->exists()) {
            return;
        }

        foreach ($customers as $index => $customer) {
            for ($v = 0; $v < 3 + $index % 5; $v++) {
                DB::table('customer_browsing_history')->insertOrIgnore(['customer_id' => $customer['id'], 'store_product_id' => $ids[crc32("view-{$index}-{$v}") % count($ids)], 'viewed_at' => now()->subHours($v * 7 + $index)]);
            }

            if ($index % 3 === 0) {
                $balance = 0;

                foreach ([['refund', 1850, 'Refund for a returned item'], ['promotion', 1000, 'Welcome gift'], ['order_payment', -700, null]] as $step => [$type, $amount, $note]) {
                    $balance += $amount;
                    DB::table('customer_credit_entries')->insert(['customer_id' => $customer['id'], 'type' => $type, 'amount_minor' => $amount, 'balance_after_minor' => $balance, 'note' => $note, 'created_at' => now()->subDays(9 - $step * 3)]);
                }
            }

            if ($index % 2 === 0) {
                DB::table('customer_payment_methods')->insert(['customer_id' => $customer['id'], 'gateway_code' => 'stripe', 'provider_reference' => Crypt::encryptString('pm_demo_'.$customer['id']), 'brand' => $index % 4 === 0 ? 'visa' : 'mastercard', 'last4' => $index % 4 === 0 ? '4242' : '4444', 'exp_month' => 8, 'exp_year' => 2029, 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Primary photo of a central product as the order line keeps it (checkout copies the card photo). */
    private function orderImage(int $productId): ?string
    {
        $media = DB::table('catalog_media')->where('mediable_type', Product::class)->where('mediable_id', $productId)->where('type', 'image')
            ->orderByDesc('is_primary')->orderBy('sort_order')->first(['path', 'avif_path', 'webp_path']);

        return $media === null ? null : '/storage/'.($media->webp_path ?: $media->avif_path ?: $media->path);
    }
}
