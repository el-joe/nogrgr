<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| New central products the store declined (decision #181). "Pending review" is never
| stored: it is computed as offered central products with neither a `store_products` row
| (approved) nor a row here (rejected). One slim row per rejected product, keyed by the
| CENTRAL `products.id`; deleting the row puts the product back under Pending. No central
| data is copied (decision #65).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_product_rejections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('central_product_id')->unique();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->timestamp('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_product_rejections');
    }
};
