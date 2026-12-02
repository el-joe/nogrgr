<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| "Pay platform" charges the gateway fee on top of the amount due (decision #178, as the
| old system): `amount` stays the principal that settles the order, `gateway_fee` (USD
| minor units) is what the store paid on top; total charged = amount + gateway_fee.
| Manual settlements recorded by an admin carry no fee.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_settlements', function (Blueprint $table): void {
            $table->unsignedBigInteger('gateway_fee')->default(0)->after('product_cost');
        });
    }

    public function down(): void
    {
        Schema::table('order_settlements', function (Blueprint $table): void {
            $table->dropColumn('gateway_fee');
        });
    }
};
