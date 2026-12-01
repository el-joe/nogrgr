<?php

namespace App\Modules\Catalog\Http\Controllers\Vendor\Requests;

use App\Modules\Catalog\DataTables\Vendor\VendorTenantChangesDataTable;
use App\Modules\Catalog\Http\Requests\Vendor\VendorTenantChangeListRequest;
use App\Shared\Http\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Vendor › Requests "store changes" tab data (plan B8): the store's countries / categories
 * change requests and their review notes. Submitting stays in Settings › General and
 * Vendor › Categories; this endpoint only lists (requests.tenant-changes.view).
 */
class TenantChangeRequestController extends Controller
{
    public function data(VendorTenantChangeListRequest $request, VendorTenantChangesDataTable $table): JsonResponse
    {
        return $table->toJson($request->filters());
    }
}
