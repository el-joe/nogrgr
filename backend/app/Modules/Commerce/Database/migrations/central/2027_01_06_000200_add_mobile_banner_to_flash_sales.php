<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Standard banner sizes (decision #214): a flash sale banner has a desktop AND a phone image; their stored sizes flag art that does not match the standard.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flash_sales', function (Blueprint $table): void {
            $table->unsignedInteger('banner_width')->nullable()->after('banner_path');
            $table->unsignedInteger('banner_height')->nullable()->after('banner_width');
            $table->string('mobile_banner_path')->nullable()->after('banner_height');
            $table->unsignedInteger('mobile_banner_width')->nullable()->after('mobile_banner_path');
            $table->unsignedInteger('mobile_banner_height')->nullable()->after('mobile_banner_width');
        });
    }

    public function down(): void
    {
        Schema::table('flash_sales', function (Blueprint $table): void {
            $table->dropColumn(['banner_width', 'banner_height', 'mobile_banner_path', 'mobile_banner_width', 'mobile_banner_height']);
        });
    }
};
