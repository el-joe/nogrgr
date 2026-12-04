<?php

namespace Database\Seeders;

use App\Modules\Catalog\Support\DemoCatalog\DemoCatalog;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Seeding\Demo\CatalogStep;
use App\Shared\Seeding\Demo\DemoContext;
use App\Shared\Seeding\Demo\DemoImagePack;
use App\Shared\Seeding\Demo\DemoMediaImporter;
use App\Shared\Seeding\Demo\DemoPurge;
use App\Shared\Seeding\Demo\PromotionStep;
use App\Shared\Seeding\Demo\TenantStep;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Realistic, deterministic demo data (`php artisan nogrgr:seed-demo`): ~5.4k central
 * products in 100 categories (24 parents) with brands, variants, prices, stock, SEO fields,
 * ar / en content and AVIF images from the demo image pack, central banners / flash sales /
 * coupons / badges, and per demo store a selection of that catalogue (decision #65) with
 * customers, orders, reviews and favourites. Runs LiveSeeder first when the production
 * defaults are missing. Idempotent (keyed rows), `fresh` removes the previous demo rows first.
 */
class DemoSeeder extends Seeder
{
    /** @var list<string> */
    public array $tenants = ['demo-store', 'demo-market'];

    public ?int $limit = null;

    public bool $fresh = false;

    public bool $platformDemo = false;

    public ?string $zip = null;

    public ?DemoContext $context = null;

    /**
     * @param  list<string>  $tenants
     */
    public function using(array $tenants, ?int $limit = null, bool $fresh = false, bool $platformDemo = false, ?string $zip = null): static
    {
        $this->tenants = $tenants;
        $this->limit = $limit;
        $this->fresh = $fresh;
        $this->platformDemo = $platformDemo;
        $this->zip = $zip;

        return $this;
    }

    public function run(): void
    {
        $pack = new DemoImagePack($this->zip);

        if (! $pack->exists()) {
            throw new RuntimeException('The demo image pack is missing: '.$pack->zipPath().'. Create it with `php artisan demo:images:generate --zip`.');
        }

        if (! LiveSeeder::isSeeded()) {
            $this->command?->info('Production defaults missing, running LiveSeeder first...');
            $this->call(LiveSeeder::class, true);
        }

        $this->context = $context = new DemoContext(
            catalog: new DemoCatalog,
            pack: $pack,
            media: new DemoMediaImporter(app(ImageOptimizer::class), $pack),
            tenantSlugs: $this->tenants,
            productLimit: $this->limit,
            platformDemo: $this->platformDemo,
            command: $this->command,
        );

        try {
            $pack->extract();
            $context->info('Image pack extracted: '.$pack->count().' AVIF files.');

            if ($this->fresh) {
                (new DemoPurge($context))->run();
            }

            $catalog = new CatalogStep($context);
            $catalog->run();
            (new PromotionStep($context))->run();

            if ($this->tenants !== []) {
                (new TenantStep($context, $catalog))->run();
            }

            $context->stat('images encoded', $context->media->imported);
            $context->stat('images re-used', $context->media->reused);
        } finally {
            $context->finish();
            $context->media->save();
            $pack->cleanup();
        }
    }
}
