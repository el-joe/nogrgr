<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Catalog\Services\BadgeService;
use Illuminate\Database\Seeder;

/**
 * Catalogue system rows: the five product badges (New in, Best selling, Featured,
 * Recommended, Trending now). Idempotent.
 */
class CatalogDefaultsSeeder extends Seeder
{
    public function run(BadgeService $badges): void
    {
        $badges->ensureBadges();
    }
}
