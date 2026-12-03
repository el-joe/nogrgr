<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Decision #213: the store's gateway webhook is created automatically with the store's own
| keys (Stripe webhook endpoint / PayPal webhook). The endpoint id, the mode it was created
| for and its state are kept with the row; the signing secret / webhook id stays inside the
| encrypted `credentials`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_payment_gateways', function (Blueprint $table): void {
            $table->string('webhook_endpoint_id', 191)->nullable()->after('last_error');
            $table->string('webhook_mode', 8)->nullable()->after('webhook_endpoint_id');
            $table->string('webhook_status', 16)->nullable()->after('webhook_mode');
            $table->string('webhook_error', 500)->nullable()->after('webhook_status');
        });
    }

    public function down(): void
    {
        Schema::table('store_payment_gateways', function (Blueprint $table): void {
            $table->dropColumn(['webhook_endpoint_id', 'webhook_mode', 'webhook_status', 'webhook_error']);
        });
    }
};
