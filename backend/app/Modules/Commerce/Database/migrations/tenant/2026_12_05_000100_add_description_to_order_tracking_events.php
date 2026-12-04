<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_tracking_events', function (Blueprint $table): void {
            $table->string('description', 500)->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('order_tracking_events', fn (Blueprint $table) => $table->dropColumn('description'));
    }
};
