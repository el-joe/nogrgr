<?php

use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
| New stores start with a text logo of the store name (provisioning). Existing stores that
| never set a logo get the same default: no saved logo style and no uploaded image. Stores
| with a logo are untouched. Runs per store.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_settings') || ! function_exists('tenant') || tenant() === null) {
            return;
        }

        app(StoreSettingsService::class)->useDefaultTextLogo((string) tenant()->getAttribute('name'));
    }

    public function down(): void
    {
        // The default cannot be told apart from a text logo the owner saved later: kept.
    }
};
