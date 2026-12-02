<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Decision #187: a store translation run may cover selected parts of the store only.
 * `sections` = list of StoreTranslationSection values; null = the whole store (as before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_translation_runs', function (Blueprint $table): void {
            $table->json('sections')->nullable()->after('trigger');
        });
    }

    public function down(): void
    {
        Schema::table('store_translation_runs', function (Blueprint $table): void {
            $table->dropColumn('sections');
        });
    }
};
