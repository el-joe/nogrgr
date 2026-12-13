<?php

namespace App\Modules\Storefront\Policies;

use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Database\Eloquent\Model;

/**
 * Store design › Menus (StoreMenuColumn / StoreMenuLink, tenant DB): staff need
 * `store.menus.view` to see the menus and `store.menus.manage` to change them. Routes are
 * already scoped to the signed-in store; this keeps every action behind the permission
 * even when a route is reached through another middleware group.
 */
class StoreMenuPolicy
{
    public function viewAny(VendorStaff $staff): bool
    {
        return $staff->can('store.menus.view');
    }

    public function create(VendorStaff $staff): bool
    {
        return $staff->can('store.menus.manage');
    }

    public function update(VendorStaff $staff, Model $item): bool
    {
        return $staff->can('store.menus.manage');
    }

    public function delete(VendorStaff $staff, Model $item): bool
    {
        return $staff->can('store.menus.manage');
    }
}
