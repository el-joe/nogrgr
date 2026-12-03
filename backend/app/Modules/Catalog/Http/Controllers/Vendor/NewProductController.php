<?php

namespace App\Modules\Catalog\Http\Controllers\Vendor;

use App\Modules\Catalog\DataTables\Vendor\NewProductsDataTable;
use App\Modules\Catalog\Http\Requests\Vendor\ImportProductsRequest;
use App\Modules\Catalog\Http\Requests\Vendor\NewProductListRequest;
use App\Modules\Catalog\Http\Requests\Vendor\ReviewProductsRequest;
use App\Modules\Catalog\Services\Vendor\NewProductReviewService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * New products review (VEN-011 / 011a, decision #181): central products offered to the
 * store wait under Pending until the vendor approves (import = selection row) or rejects
 * them; Rejected lists the declined ones with restore. Preview, single and bulk actions.
 */
class NewProductController extends Controller
{
    public function __construct(
        private readonly NewProductReviewService $review,
        private readonly StoreCatalogService $catalog,
    ) {}

    public function index(NewProductListRequest $request): View
    {
        return view('catalog::vendor.products.new', [
            'tab' => $request->tab(),
            'categoryOptions' => $this->review->categoryOptions(),
            'pendingCount' => $this->review->pendingCount(fresh: true),
            'rejectedCount' => $this->review->rejectedCount(),
            // No approved categories = nothing offered (decision #197): the page says why.
            'hasCategories' => StoreSellingCategories::approved(tenant() instanceof Tenant ? tenant() : null) !== [],
        ]);
    }

    public function data(NewProductListRequest $request, NewProductsDataTable $table): JsonResponse
    {
        return $table->forTab($request->tab())->toJson($request->filters());
    }

    public function show(int $central, StoreProductPricingService $pricing): View
    {
        try {
            $product = $this->review->previewable($central)->load(['media', 'variants']);
        } catch (DomainException) {
            abort(404);
        }

        $countries = $pricing->countriesFor($product);

        return view('catalog::vendor.products._preview', [
            'product' => $product,
            'countries' => $countries,
            'imported' => in_array($product->id, $this->catalog->importedCentralIds(), true),
            'rejected' => $this->review->isRejected($product->id),
            'defaultPercentage' => $pricing->defaultPercentage(),
            'unit' => $pricing->defaultUnit($product),
        ]);
    }

    /**
     * Approve: the selected (or every) pending product joins the store.
     */
    public function import(ImportProductsRequest $request): JsonResponse
    {
        try {
            $count = $this->review->approve($request->ids());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(trans_choice('catalog::vendor.new.imported', $count, ['count' => $count]), ['imported' => $count, 'pending' => $this->review->pendingCount(fresh: true)]);
    }

    public function reject(ReviewProductsRequest $request): JsonResponse
    {
        try {
            $count = $this->review->reject($request->toData());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(trans_choice('catalog::vendor.new.rejected_done', $count, ['count' => $count]), ['rejected' => $count, 'pending' => $this->review->pendingCount(fresh: true)]);
    }

    public function restore(ReviewProductsRequest $request): JsonResponse
    {
        try {
            $count = $this->review->restore($request->toData());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(trans_choice('catalog::vendor.new.restored_done', $count, ['count' => $count]), ['restored' => $count, 'pending' => $this->review->pendingCount(fresh: true)]);
    }
}
