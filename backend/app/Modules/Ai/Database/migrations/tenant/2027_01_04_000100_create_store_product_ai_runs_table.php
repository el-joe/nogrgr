<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * History of the product AI actions (decision #218, tenant DB): one row per "Generate
 * social media posts" / "Fetch AI price data" run of a store product — the settings it was
 * asked with, its state and, once finished, a snapshot of what it produced (so History can
 * show it after the saved posts / prices were regenerated). Kept for the plan's
 * `ai_social_history_days` / `ai_price_history_days`.
 * The saved posts / price rows point to the run that last wrote them (`run_id`); a price
 * row remembers whether its run may look at the product image (`use_image`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_product_ai_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_product_id')->constrained('store_products')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20)->default('queued');
            $table->json('settings')->nullable();
            $table->json('results')->nullable();
            $table->unsignedSmallInteger('items')->default(0);
            $table->unsignedSmallInteger('failed_items')->default(0);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['store_product_id', 'kind', 'created_at']);
            $table->index(['kind', 'created_at']);
        });

        Schema::table('store_product_social_posts', function (Blueprint $table): void {
            $table->unsignedBigInteger('run_id')->nullable()->after('store_product_id');
            $table->string('tone', 20)->nullable()->after('with_image');
        });

        Schema::table('store_product_price_data', function (Blueprint $table): void {
            $table->unsignedBigInteger('run_id')->nullable()->after('store_product_id');
            $table->boolean('use_image')->default(true)->after('stage');
        });
    }

    public function down(): void
    {
        Schema::table('store_product_price_data', function (Blueprint $table): void {
            $table->dropColumn(['run_id', 'use_image']);
        });

        Schema::table('store_product_social_posts', function (Blueprint $table): void {
            $table->dropColumn(['run_id', 'tone']);
        });

        Schema::dropIfExists('store_product_ai_runs');
    }
};
