<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Store setup quick picks (decision #203): the admin chooses which active countries show as
 * one-tap chips on the vendor setup wizard's Countries step, and in which order. Existing rows
 * get the eight chips that used to be hard-coded (SA, AE, KW, BH, QA, OM, EG, JO), in that order.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const DEFAULTS = ['SA', 'AE', 'KW', 'BH', 'QA', 'OM', 'EG', 'JO'];

    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table): void {
            $table->boolean('is_quick_pick')->default(false)->after('is_active');
            $table->unsignedSmallInteger('quick_pick_order')->nullable()->after('is_quick_pick');
            $table->index(['is_quick_pick', 'quick_pick_order']);
        });

        foreach (self::DEFAULTS as $index => $iso2) {
            DB::table('countries')->where('iso2', $iso2)->update(['is_quick_pick' => true, 'quick_pick_order' => $index + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('countries', function (Blueprint $table): void {
            $table->dropIndex(['is_quick_pick', 'quick_pick_order']);
            $table->dropColumn(['is_quick_pick', 'quick_pick_order']);
        });
    }
};
