<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional deposit on a request payment (1–99 % of the amount): the store pays the deposit or
 * the full amount, then the remaining balance (status partially_paid in between).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_request_payments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('deposit_percent')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_request_payments', function (Blueprint $table): void {
            $table->dropColumn('deposit_percent');
        });
    }
};
