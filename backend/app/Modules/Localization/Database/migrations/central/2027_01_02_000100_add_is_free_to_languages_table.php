<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free languages return (decision #184, supersedes the "every other language is paid"
 * part of #45): a free language is generated once by the admin and any store switches it
 * on without payment. ar / en are free by definition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('languages', function (Blueprint $table): void {
            $table->boolean('is_free')->default(false)->after('price_minor');
        });

        DB::table('languages')->whereIn('code', ['ar', 'en'])->update(['is_free' => true]);
    }

    public function down(): void
    {
        Schema::table('languages', function (Blueprint $table): void {
            $table->dropColumn('is_free');
        });
    }
};
