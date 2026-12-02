<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Trending-now ranking (decision #173): one small row per store product that sold in the
| last 72 hours, with its sales-velocity score. Rebuilt by Catalog\Jobs\RefreshBadgeAutoFill
| from Reporting's product_daily_facts, so the storefront never aggregates orders per request.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_trending_scores', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_product_id');
            $table->unsignedInteger('score')->comment('units / (1 + hours since the sale), x 1000');
            $table->timestamp('computed_at');

            $table->unique(['tenant_id', 'store_product_id'], 'pts_unique');
            $table->index(['tenant_id', 'score'], 'pts_rank_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_trending_scores');
    }
};
