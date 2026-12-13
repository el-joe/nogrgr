<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Persistent storefront product index (decision #223): one row per sellable store product per
| selling country, priced by the pricing services when the product changes (ProductIndexer),
| read with SQL paging / filters / sorts by ProductIndex + ProductListing. Replaces the
| in-memory index that RebuildProductIndex rebuilt per store × country × language.
|
| Money columns are USD minor units. `price/regular/compare/discount` are the values without a
| flash sale, `flash_*` the values while the live flash sale (`flash_starts_at`..`flash_ends_at`)
| runs: readers pick one at read time, so a sale ending needs no rebuild. `flash_boundary_at`
| = next start / end of a sale covering the product (storefront:reindex-flash re-prices it then).
| Language-dependent fields (name, slug, summary, label ids, variation options) live per language
| in `locales`; `option_values` holds "attributeId:option" per language for the variation filters.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_product_index', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_product_id');
            $table->unsignedBigInteger('country_id');
            $table->json('visible_country_ids')->nullable();
            $table->integer('sort_order')->default(0);
            $table->string('sku')->nullable();
            $table->string('image', 1024)->nullable();
            $table->string('image2', 1024)->nullable();
            $table->json('locales');
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('regular');
            $table->unsignedBigInteger('compare')->nullable();
            $table->unsignedTinyInteger('discount')->nullable();
            $table->string('flash_key', 64)->nullable();
            $table->decimal('flash_percentage', 6, 2)->nullable();
            $table->dateTime('flash_starts_at')->nullable();
            $table->dateTime('flash_ends_at')->nullable();
            $table->unsignedBigInteger('flash_price')->nullable();
            $table->unsignedBigInteger('flash_regular')->nullable();
            $table->unsignedBigInteger('flash_compare')->nullable();
            $table->unsignedTinyInteger('flash_discount')->nullable();
            $table->dateTime('flash_boundary_at')->nullable();
            $table->boolean('in_stock');
            $table->integer('stock_left')->nullable();
            $table->boolean('has_variants')->default(false);
            $table->boolean('featured')->default(false);
            $table->unsignedInteger('sold_count')->default(0);
            $table->double('rating')->default(0);
            $table->unsignedInteger('review_count')->default(0);
            $table->unsignedBigInteger('product_created_at')->default(0);
            $table->unsignedBigInteger('product_updated_at')->default(0);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->json('category_ids');
            $table->json('badge_ids');
            $table->json('badge_positions');
            $table->json('option_values');
            $table->timestamp('indexed_at')->nullable();

            $table->unique(['store_product_id', 'country_id']);
            $table->index(['country_id', 'sort_order', 'store_product_id'], 'sf_index_store_order');
            $table->index(['country_id', 'product_created_at'], 'sf_index_newest');
            $table->index(['country_id', 'sold_count'], 'sf_index_sold');
            $table->index('flash_boundary_at', 'sf_index_flash_boundary');
            $table->index('flash_key', 'sf_index_flash_key');
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            // Multi-valued index: category filters (JSON_OVERLAPS) read it instead of scanning the rows.
            DB::statement('ALTER TABLE storefront_product_index ADD INDEX sf_index_categories ((CAST(category_ids AS SIGNED ARRAY)))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_product_index');
    }
};
