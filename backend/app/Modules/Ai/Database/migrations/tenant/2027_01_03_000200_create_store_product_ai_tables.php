<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI outputs of a store product (decision #185, tenant DB): they are store data, keyed by
 * the store product — never columns on the central product, nothing copied from central.
 *
 * `store_product_price_data`: the saved result of "Fetch AI price data" per selling
 * country — status of the queued run, the identified product, market statistics in USD
 * minor units, the cited sources and when it was fetched.
 * `store_product_social_posts`: one saved post per platform and language — caption,
 * hashtags, the vendor's edited text and an optional AI image on the store's public disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_product_price_data', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_product_id')->constrained('store_products')->cascadeOnDelete();
            $table->unsignedBigInteger('country_id');
            $table->string('status', 20)->default('queued');
            $table->string('stage', 20)->nullable();
            $table->json('identity')->nullable();
            $table->unsignedBigInteger('min_minor')->nullable();
            $table->unsignedBigInteger('median_minor')->nullable();
            $table->unsignedBigInteger('max_minor')->nullable();
            $table->unsignedBigInteger('suggested_minor')->nullable();
            $table->unsignedBigInteger('own_price_minor')->nullable();
            $table->string('suggestion_basis', 30)->nullable();
            $table->json('sources')->nullable();
            $table->unsignedSmallInteger('sample_size')->default(0);
            $table->json('rejected')->nullable();
            $table->string('error', 500)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['store_product_id', 'country_id']);
            $table->index(['status', 'requested_at']);
        });

        Schema::create('store_product_social_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_product_id')->constrained('store_products')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->string('locale', 10);
            $table->string('status', 20)->default('queued');
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->text('text')->nullable();
            $table->boolean('with_image')->default(false);
            $table->string('image_path', 500)->nullable();
            $table->string('image_error', 500)->nullable();
            $table->string('error', 500)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['store_product_id', 'platform', 'locale'], 'store_product_social_posts_unique');
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_product_social_posts');
        Schema::dropIfExists('store_product_price_data');
    }
};
