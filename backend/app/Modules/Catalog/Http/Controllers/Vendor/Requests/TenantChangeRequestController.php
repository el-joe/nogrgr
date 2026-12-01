<?php

namespace App\Modules\Catalog\Http\Controllers\Vendor\Requests;

use App\Modules\Catalog\DataTables\Vendor\VendorTenantChangesDataTable;
use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Http\Requests\Vendor\VendorTenantChangeListRequest;
use App\Modules\Catalog\Services\Requests\TenantChangeService;
use App\Modules\Catalog\Services\Requests\VendorRequestService;
use App\Modules\Identity\Models\VendorStaff;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vendor › Requests "store changes" (plan B8, nav vendor.requests.tenant-changes.index):
 * the store's countries / categories change requests and their review notes, in the
 * requests hub style. Submitting stays in Settings › General and Vendor › Categories;
 * this page only lists (requests.tenant-changes.view).
 *
 * index() view data: $tabs (hub tabs), $stats {total, pending, approved}, $statuses,
 *   $types, $dataUrl, $askCountriesUrl / $askCategoriesUrl (null without the permission).
 */
class TenantChangeRequestController extends Controller
{
    public function index(Request $request, VendorRequestService $requests, TenantChangeService $changes): View
    {
        $staff = $request->user('vendor');
        abort_unless($staff instanceof VendorStaff, 403);

        return view('catalog::vendor.requests.tenant-changes', [
            'tabs' => $requests->tabs($staff),
            'stats' => $changes->statsFor(VendorRequestService::tenantId()),
            'statuses' => TenantChangeStatus::options(),
            'types' => TenantChangeType::options(),
            'dataUrl' => vendor_route('requests.tenant-changes.data'),
            'askCountriesUrl' => $staff->can('settings.general.view') ? vendor_route('settings.general') : null,
            'askCategoriesUrl' => $staff->can('catalog.categories.view') ? vendor_route('catalog.categories.index') : null,
        ]);
    }

    public function data(VendorTenantChangeListRequest $request, VendorTenantChangesDataTable $table): JsonResponse
    {
        return $table->toJson($request->filters());
    }
}
