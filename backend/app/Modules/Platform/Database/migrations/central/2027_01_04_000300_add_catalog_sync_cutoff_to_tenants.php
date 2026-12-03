<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Initial catalog sync cut-off (decision #205). `catalog_synced_at` = the moment the store
 * received the central catalog that existed when it opened; `catalog_sync_category_ids` =
 * the top-level categories it was approved for at that moment. Central products published
 * up to the cut-off in those categories (or assigned to the store by then) joined the store
 * directly and never show under New products; everything offered later is reviewed there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->timestamp('catalog_synced_at')->nullable()->after('provisioned_at');
            $table->json('catalog_sync_category_ids')->nullable()->after('catalog_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['catalog_synced_at', 'catalog_sync_category_ids']);
        });
    }
};
