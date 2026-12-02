<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default display currency (old "is_default" flag): the currency shoppers see when
 * neither their own pick nor their country's currency applies. Exactly one row carries
 * it; USD until an admin chooses another. Display only: charging stays USD (decision #87).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->boolean('is_default')->default(false)->after('is_base');
        });

        DB::table('currencies')->where('code', 'USD')->update(['is_default' => true]);
    }

    public function down(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->dropColumn('is_default');
        });
    }
};
