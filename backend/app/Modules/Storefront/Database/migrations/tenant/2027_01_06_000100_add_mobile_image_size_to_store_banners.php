<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Standard banner sizes (decision #214): the stored phone image size of a store banner.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_banners', function (Blueprint $table): void {
            $table->unsignedInteger('mobile_image_width')->nullable()->after('mobile_image_path');
            $table->unsignedInteger('mobile_image_height')->nullable()->after('mobile_image_width');
        });
    }

    public function down(): void
    {
        Schema::table('store_banners', function (Blueprint $table): void {
            $table->dropColumn(['mobile_image_width', 'mobile_image_height']);
        });
    }
};
