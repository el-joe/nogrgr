<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Store override of the platform's product labels (decision #175): the ids of the central
| labels this store hides on one of its products. Labels themselves and their assignment
| stay central (decision #65); null = the store shows every label of the product.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_products', function (Blueprint $table): void {
            $table->json('hidden_label_ids')->nullable()->after('badge_ids');
        });
    }

    public function down(): void
    {
        Schema::table('store_products', function (Blueprint $table): void {
            $table->dropColumn('hidden_label_ids');
        });
    }
};
