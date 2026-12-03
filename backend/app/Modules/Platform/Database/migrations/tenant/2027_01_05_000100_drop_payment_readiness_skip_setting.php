<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Decision #212: "Set up a payment gateway" is mandatory — the "Skip for now" of the setup
| checklist is gone, so a stored skip no longer counts. Removing it turns every skipped
| store's step back to not done. Runs per store.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_settings')) {
            DB::table('store_settings')->where('key', 'payment_readiness_skipped_at')->delete();
        }
    }

    public function down(): void
    {
        // The skip cannot be restored: the option no longer exists.
    }
};
