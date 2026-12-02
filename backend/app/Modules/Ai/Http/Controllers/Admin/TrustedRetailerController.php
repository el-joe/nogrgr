<?php

namespace App\Modules\Ai\Http\Controllers\Admin;

use App\Modules\Ai\DataTables\TrustedRetailersDataTable;
use App\Modules\Ai\Http\Requests\Admin\TrustedRetailerRequest;
use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Services\PriceFinder\TrustedRetailerService;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin › Integrations › AI › Trusted retailers (decision #187): the per-country retailer
 * list of the AI price finder. View = integrations.view, changes = integrations.manage.
 */
class TrustedRetailerController extends Controller
{
    public function __construct(
        private readonly TrustedRetailerService $retailers,
        private readonly CountryRepositoryContract $countries,
    ) {}

    public function index(): View
    {
        return view('ai::admin.retailers.index', ['countries' => $this->countries->options()]);
    }

    public function data(Request $request, TrustedRetailersDataTable $table): JsonResponse
    {
        return $table->toJsonFromRequest($request, TrustedRetailersDataTable::FILTERS);
    }

    public function create(): View
    {
        return view('ai::admin.retailers.form', ['retailer' => null, 'countries' => $this->countries->options()]);
    }

    public function store(TrustedRetailerRequest $request): JsonResponse
    {
        try {
            $retailer = $this->retailers->create($request->payload());
        } catch (DomainException $exception) {
            return JsonResponder::validation(['domain' => [$exception->getMessage()]]);
        }

        return JsonResponder::created((string) __('ai::retailers.created', ['name' => $retailer->name]), redirect: route('admin.ai.retailers.index'));
    }

    public function edit(TrustedRetailer $retailer): View
    {
        return view('ai::admin.retailers.form', ['retailer' => $retailer, 'countries' => $this->countries->options()]);
    }

    public function update(TrustedRetailerRequest $request, TrustedRetailer $retailer): JsonResponse
    {
        try {
            $this->retailers->update($retailer, $request->payload());
        } catch (DomainException $exception) {
            return JsonResponder::validation(['domain' => [$exception->getMessage()]]);
        }

        return JsonResponder::success((string) __('ai::retailers.updated', ['name' => $retailer->name]), redirect: route('admin.ai.retailers.index'));
    }

    public function destroy(TrustedRetailer $retailer): JsonResponse
    {
        $name = $retailer->name;
        $this->retailers->delete($retailer);

        return JsonResponder::success((string) __('ai::retailers.deleted', ['name' => $name]));
    }
}
