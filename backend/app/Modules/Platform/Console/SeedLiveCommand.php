<?php

namespace App\Modules\Platform\Console;

use Database\Seeders\LiveSeeder;
use Illuminate\Console\Command;

/**
 * Installs the production defaults (LiveSeeder). Idempotent, safe to re-run in production.
 */
class SeedLiveCommand extends Command
{
    protected $signature = 'nogrgr:seed-live';

    protected $description = 'Install or refresh the production defaults (permissions, countries, currencies, languages, plans, templates...) without any demo data';

    public function handle(): int
    {
        $seeder = (new LiveSeeder)->setContainer($this->laravel)->setCommand($this);
        $started = microtime(true);

        $this->components->info('Seeding production defaults (idempotent)...');
        $seeder->run();

        $this->table(
            ['Step', 'Table', 'Before', 'After', 'Added'],
            array_map(static fn (array $row): array => [$row['step'], $row['table'], $row['before'], $row['after'], '+'.max(0, $row['after'] - $row['before'])], $seeder->report),
        );
        $this->components->info(sprintf('Done in %.1fs. Create the first admin with `php artisan admin:create` if none exists.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
