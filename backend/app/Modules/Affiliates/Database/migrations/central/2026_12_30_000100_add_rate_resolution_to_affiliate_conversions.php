<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Affiliate commission precedence (decision #177): a conversion that has both a promo
| code and the same affiliate's referral link snapshots the second rate
| (`alt_commission_*`) so the higher commission is paid on the first payment;
| `store_override` marks a commission taken from tenants.affiliate_commission_bps.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affiliate_conversions', function (Blueprint $table): void {
            $table->string('alt_commission_type', 20)->nullable()->after('commission_value');
            $table->unsignedInteger('alt_commission_value')->nullable()->after('alt_commission_type');
            $table->boolean('store_override')->default(false)->after('alt_commission_value');
        });
    }

    public function down(): void
    {
        Schema::table('affiliate_conversions', function (Blueprint $table): void {
            $table->dropColumn(['alt_commission_type', 'alt_commission_value', 'store_override']);
        });
    }
};
