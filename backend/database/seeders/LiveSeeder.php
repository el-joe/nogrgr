<?php

namespace Database\Seeders;

use App\Modules\Billing\Database\Seeders\PlanSeeder;
use App\Modules\Catalog\Database\Seeders\CatalogDefaultsSeeder;
use App\Modules\Catalog\Database\Seeders\ProductLabelSeeder;
use App\Modules\Content\Database\Seeders\ContentStarterSeeder;
use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Integrations\Database\Seeders\IntegrationDefaultsSeeder;
use App\Modules\Inventory\Database\Seeders\DefaultBranchSeeder;
use App\Modules\Localization\Database\Seeders\CitySeeder;
use App\Modules\Localization\Database\Seeders\CountrySeeder;
use App\Modules\Localization\Database\Seeders\CurrencySeeder;
use App\Modules\Localization\Database\Seeders\LanguageSeeder;
use App\Modules\Notifications\Database\Seeders\EmailTemplateSeeder;
use App\Modules\Shipping\Database\Seeders\FixedShippingCostSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Production defaults of a fresh install (`php artisan nogrgr:seed-live`), nothing else:
 * permissions and roles, countries, cities, currencies, languages (ar / en), the default
 * branch, central website starter content (pages, FAQs, blog) + the theme catalogue,
 * subscription plans, notification e-mail templates, product badges and starter labels,
 * fixed shipping rates, business settings defaults and the payment gateway registry. No users, products or demo content.
 *
 * Idempotent and safe on production: every step upserts or creates only what is missing,
 * and never overwrites a value the admin changed (rates, prices, settings, edited content).
 * Run it again after an update to pick up new defaults (new permissions, e-mail events...).
 */
class LiveSeeder extends Seeder
{
    /**
     * Step label => [seeder class, tables whose row counts are reported].
     *
     * @var array<string, array{0: class-string<Seeder>, 1: list<string>}>
     */
    public const STEPS = [
        'Permissions & roles' => [CentralPermissionSeeder::class, ['permissions', 'roles']],
        'Countries' => [CountrySeeder::class, ['countries']],
        'Cities' => [CitySeeder::class, ['cities']],
        'Currencies' => [CurrencySeeder::class, ['currencies']],
        'Languages' => [LanguageSeeder::class, ['languages']],
        'Default branch' => [DefaultBranchSeeder::class, ['branches']],
        'Website content & theme catalogue' => [ContentStarterSeeder::class, ['pages', 'faqs', 'blog_posts', 'themes', 'theme_categories']],
        'Subscription plans' => [PlanSeeder::class, ['plans']],
        'Product badges' => [CatalogDefaultsSeeder::class, ['product_badges']],
        'Product labels' => [ProductLabelSeeder::class, ['product_labels']],
        'Fixed shipping rates' => [FixedShippingCostSeeder::class, ['shipping_fixed_costs']],
        'E-mail templates' => [EmailTemplateSeeder::class, ['email_templates']],
        'Settings defaults & payment gateways' => [IntegrationDefaultsSeeder::class, ['integration_settings', 'payment_gateways']],
    ];

    /**
     * @var list<array{step: string, table: string, before: int, after: int, seconds: float}>
     */
    public array $report = [];

    public function run(): void
    {
        $this->report = [];

        foreach (self::STEPS as $label => [$seeder, $tables]) {
            $before = $this->counts($tables);
            $started = microtime(true);

            $this->call($seeder, true);

            $seconds = round(microtime(true) - $started, 2);
            $after = $this->counts($tables);

            foreach ($tables as $table) {
                $this->report[] = ['step' => $label, 'table' => $table, 'before' => $before[$table], 'after' => $after[$table], 'seconds' => $seconds];
            }
        }
    }

    /**
     * True when the production defaults are already installed (used by the demo seeder).
     */
    public static function isSeeded(): bool
    {
        foreach (['permissions', 'countries', 'currencies', 'languages', 'plans', 'themes'] as $table) {
            if (! Schema::hasTable($table) || DB::table($table)->doesntExist()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private function counts(array $tables): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = Schema::hasTable($table) ? DB::table($table)->count() : 0;
        }

        return $counts;
    }
}
