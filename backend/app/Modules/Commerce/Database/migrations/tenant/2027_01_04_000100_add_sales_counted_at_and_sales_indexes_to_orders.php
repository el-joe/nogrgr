<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Decision #188.
| - orders.sales_counted_at: set while the order's units are counted in store_products.sold_count
|   (and central products.sold_count), so the count is changed exactly once per transition
|   (SoldCountService, idempotent under retries / repeated events).
| - Covering indexes for the "units sold since" query (home best-seller / trending rails):
|   orders by placed_at with status, order lines by order with product and quantity. EXPLAIN on
|   60k orders / 180k lines: both sides "Using index", 3.6 ms → 1.9 ms.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('sales_counted_at')->nullable();
            $table->index(['placed_at', 'status'], 'orders_placed_at_status_index');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->index(['order_id', 'store_product_id', 'quantity'], 'order_items_order_product_quantity_index');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex('order_items_order_product_quantity_index');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_placed_at_status_index');
            $table->dropColumn('sales_counted_at');
        });
    }
};
