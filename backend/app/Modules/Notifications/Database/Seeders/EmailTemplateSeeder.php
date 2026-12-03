<?php

namespace App\Modules\Notifications\Database\Seeders;

use App\Modules\Notifications\Services\EmailTemplateService;
use Illuminate\Database\Seeder;

/**
 * One e-mail template row per notification event, created from the code defaults
 * (ar + en). Idempotent: existing rows keep the admin's edits.
 */
class EmailTemplateSeeder extends Seeder
{
    public function run(EmailTemplateService $templates): void
    {
        $templates->ensureRegistry();
    }
}
