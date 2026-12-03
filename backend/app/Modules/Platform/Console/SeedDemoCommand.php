<?php

namespace App\Modules\Platform\Console;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Throwable;

/**
 * Demo data (DemoSeeder): refuses to run in production unless --force.
 */
class SeedDemoCommand extends Command
{
    protected $signature = 'nogrgr:seed-demo
        {--tenants=demo-store,demo-market : Comma separated store slugs to fill (created when missing); "none" seeds the central catalogue only}
        {--fresh : Remove the previously seeded demo rows first (only rows created by this seeder)}
        {--products= : Limit the number of products (smoke tests)}
        {--platform : Flag the first store as the platform demo store behind the theme previews (read-only, noindex)}
        {--zip= : Path of the demo image pack (default database/seed-assets/demo-images.zip)}
        {--force : Allow running in production}';

    protected $description = 'Seed realistic demo data (products, categories, promotions, stores, customers, orders, reviews) with images from the demo image pack';

    public function handle(): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->components->error('Refusing to seed demo data in production. Re-run with --force if you really mean it.');

            return self::FAILURE;
        }

        $tenants = (string) $this->option('tenants') === 'none'
            ? []
            : array_values(array_filter(array_map('trim', explode(',', (string) $this->option('tenants'))), static fn (string $slug): bool => $slug !== ''));
        $limit = $this->option('products') !== null ? max(1, (int) $this->option('products')) : null;
        $seeder = (new DemoSeeder)->setContainer($this->laravel)->setCommand($this)
            ->using($tenants, $limit, (bool) $this->option('fresh'), (bool) $this->option('platform'), $this->option('zip') ?: null);
        $started = microtime(true);

        try {
            $seeder->run();
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Result', 'Value'], array_map(static fn (string $key, mixed $value): array => [$key, (string) $value], array_keys($seeder->context?->stats ?? []), array_values($seeder->context?->stats ?? [])));
        $this->components->info(sprintf('Demo data ready in %.1fs (peak memory %.0f MB).', microtime(true) - $started, memory_get_peak_usage(true) / 1048576));

        return self::SUCCESS;
    }
}
