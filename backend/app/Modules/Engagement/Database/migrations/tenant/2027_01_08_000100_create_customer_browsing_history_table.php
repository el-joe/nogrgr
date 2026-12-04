<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Account › Browsing history (tenant DB): the last products a signed-in customer opened,
| one row per product (viewed_at refreshed on each visit).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_browsing_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('store_product_id');
            $table->timestamp('viewed_at');
            $table->unique(['customer_id', 'store_product_id']);
            $table->index(['customer_id', 'viewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_browsing_history');
    }
};
