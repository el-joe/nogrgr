<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Own-product variants get one image of their own (public disk path, ImagePlacement::ProductVariant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_product_variants', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('sku');
        });
    }

    public function down(): void
    {
        Schema::table('store_product_variants', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }
};
