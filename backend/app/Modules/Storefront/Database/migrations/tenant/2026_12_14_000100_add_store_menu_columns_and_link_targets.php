<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Store design › Menus (tenant DB): footer columns the store manages (title ar/en, order;
| `key` = the theme-default column it was seeded from) and link targets — a store page,
| category, product, built-in page or a custom URL. Footer links belong to a column,
| "legal" links to the footer bottom bar. The default footer is seeded per store by
| StoreMenuService::ensureDefaults() (storefront:sync-store-menus). Guards keep it re-runnable.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_menu_columns')) {
            Schema::create('store_menu_columns', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 32)->nullable();
                $table->json('title');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index('sort_order');
            });
        }

        if (! Schema::hasColumn('store_menu_links', 'target_type')) {
            Schema::table('store_menu_links', function (Blueprint $table): void {
                $table->foreignId('column_id')->nullable()->after('placement')->constrained('store_menu_columns')->cascadeOnDelete();
                $table->string('target_type', 16)->default('custom')->after('footer_column');
                $table->string('target_ref', 64)->nullable()->after('target_type');
                $table->index(['target_type', 'target_ref']);
            });

            Schema::table('store_menu_links', function (Blueprint $table): void {
                $table->json('label')->nullable()->change();
                $table->string('url', 500)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_menu_links', 'target_type')) {
            Schema::table('store_menu_links', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('column_id');
                $table->dropIndex(['target_type', 'target_ref']);
                $table->dropColumn(['target_type', 'target_ref']);
            });
        }

        Schema::dropIfExists('store_menu_columns');
    }
};
