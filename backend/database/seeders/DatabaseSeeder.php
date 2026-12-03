<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Central database seeder = the production defaults (LiveSeeder). Demo data: `php artisan nogrgr:seed-demo`. Tenant databases are seeded by TenantDatabaseSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(LiveSeeder::class);
    }
}
