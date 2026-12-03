<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/*
| Theme template parts (ADM-088, decision #120) removed by the client (superseding decision):
| drops the theme_parts table and the storefront.template-parts.* admin permissions (their
| role / user assignments go with them through the pivot foreign keys). down() recreates
| the table as 2026_12_24_000100_extend_themes_catalog made it, plus the two permissions.
*/
return new class extends Migration
{
    private const PERMISSIONS = ['storefront.template-parts.view', 'storefront.template-parts.manage'];

    public function up(): void
    {
        Schema::dropIfExists('theme_parts');

        $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('theme_parts')) {
            Schema::create('theme_parts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('theme_id')->constrained('themes')->cascadeOnDelete();
                $table->string('type', 32);
                $table->string('name', 120);
                $table->json('settings')->nullable();
                $table->string('preview_path')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['theme_id', 'type', 'is_default']);
            });
        }

        foreach (self::PERMISSIONS as $name) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'admin')->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
