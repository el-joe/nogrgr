<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Vendor "New products" review list (decision #181): published central products, newest
| first, one page at a time. (status, published_at) lets the page be read straight from
| the index in display order instead of sorting every published product.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['status', 'published_at'], 'products_status_published_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_status_published_at_index');
        });
    }
};
