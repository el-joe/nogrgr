<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Str;

/*
| Shared setup of the sidebar badge tests.
*/

if (! function_exists('badgeAdmin')) {
    /**
     * @param  list<string>|null  $permissions  null = super-admin
     */
    function badgeAdmin(?array $permissions = null): Admin
    {
        test()->seed(CentralPermissionSeeder::class);
        $admin = Admin::factory()->create();

        $permissions === null
            ? $admin->assignRole('super-admin')
            : $admin->givePermissionTo(['dashboard.view', ...$permissions]);

        return $admin;
    }

    function badgeTenant(array $attributes = []): Tenant
    {
        return Tenant::withoutEvents(fn (): Tenant => Tenant::query()->create([
            'name' => 'Store '.Str::upper(Str::random(4)),
            'slug' => 'badge-'.Str::lower(Str::random(10)),
            ...$attributes,
        ]));
    }
}
