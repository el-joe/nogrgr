<?php

namespace App\Modules\Catalog\Http\Controllers\Vendor;

use App\Modules\Catalog\DataTables\Vendor\OwnProductsDataTable;
use App\Modules\Catalog\Enums\OwnProductSection;
use App\Modules\Catalog\Enums\StoreProductFilter;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Http\Requests\Vendor\ListFilterRequest;
use App\Modules\Catalog\Http\Requests\Vendor\OwnProductRequest;
use App\Modules\Catalog\Http\Requests\Vendor\OwnStockRequest;
use App\Modules\Catalog\Http\Requests\Vendor\StoreToggleRequest;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Catalog\Services\Vendor\StoreStockService;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyService;
use App\Modules\Localization\Services\CountryService;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Own products (VEN-016 overview sections, 016a section page, 016b inventory, 016c
 * create / edit; Figma 12:13462 / 12:17880 / form 12:17411).
 *
 * index() view data: $sections, $total, $pricing, $counts, $statusOptions, $stockOptions,
 *   $sortOptions, $dataUrl
 * section() view data: $section, $statusOptions, $stockOptions, $sortOptions, $dataUrl
 * inventory() view data (Figma 12:17880, mobile KPI stack):
 *   $counts            {total, active, featured, low_stock, out_of_stock}
 *   $lowStockThreshold store setting used when a product has no min_stock
 *   $statusOptions, $stockOptions, $sortOptions   StoreProductFilter / StockFilter / StoreProductSort options
 *   $dataUrl           data endpoint with view=inventory (rows: id, card, meta — see OwnProductsDataTable)
 *   $settingsUrl       Settings › Notifications (threshold), null without notifications.view
 * data(): ?search, status, stock, sort, section, view=inventory.
 * stock(): PATCH {stock?, variants[id]?, min_stock?, manage_stock?} → {stock, min_stock, manage_stock, low_stock}.
 */
class OwnProductController extends Controller
{
    public function __construct(
        private readonly OwnProductService $own,
        private readonly StoreProductPricingService $pricing,
        private readonly StoreTaxonomyService $taxonomy,
        private readonly StoreStockService $stock,
    ) {}

    public function index(): View
    {
        return view('catalog::vendor.own.index', [
            'sections' => $this->own->sections(),
            'total' => $this->own->count(),
            'pricing' => $this->pricing,
            'counts' => $this->stock->counts(StoreProductSource::Own),
            'dataUrl' => vendor_route('catalog.own-products.data'),
        ] + $this->filterOptions());
    }

    public function section(string $section): View
    {
        $current = OwnProductSection::tryFrom($section) ?? abort(404);

        return view('catalog::vendor.own.section', [
            'section' => $current,
            'dataUrl' => vendor_route('catalog.own-products.data', ['section' => $current->value]),
        ] + $this->filterOptions());
    }

    public function inventory(Request $request): View
    {
        return view('catalog::vendor.own.inventory', [
            'counts' => $this->stock->counts(StoreProductSource::Own),
            'lowStockThreshold' => $this->stock->threshold(),
            'dataUrl' => vendor_route('catalog.own-products.data', ['view' => 'inventory']),
            'settingsUrl' => $request->user('vendor')?->can('notifications.view') ? vendor_route('settings.notifications') : null,
        ] + $this->filterOptions());
    }

    public function data(ListFilterRequest $request, OwnProductsDataTable $table): JsonResponse
    {
        return $table->forInventory($request->query('view') === 'inventory')->toJson($request->filters());
    }

    public function create(StoreCatalogService $catalog, CountryService $countries): View
    {
        return view('catalog::vendor.own.form', $this->formData(new StoreProduct(['is_active' => true, 'manage_stock' => true, 'is_taxable' => true]), $catalog, $countries));
    }

    public function store(OwnProductRequest $request): JsonResponse
    {
        $product = $this->own->create($request->toData());

        return JsonResponder::success((string) __('catalog::vendor.own.created'), ['id' => $product->id], vendor_route('catalog.own-products.edit', ['product' => $product->id]));
    }

    public function edit(Request $request, int $product, StoreCatalogService $catalog, CountryService $countries): View
    {
        $own = $this->own->find($product)->load(['variants', 'media']);
        $this->authorizeForUser($request->user('vendor'), 'update', $own);

        return view('catalog::vendor.own.form', $this->formData($own, $catalog, $countries));
    }

    public function update(OwnProductRequest $request, int $product): JsonResponse
    {
        $own = $this->own->find($product);
        $this->authorizeForUser($request->user('vendor'), 'update', $own);
        $this->own->update($own, $request->toData());

        return JsonResponder::success((string) __('catalog::vendor.own.updated'), redirect: vendor_route('catalog.own-products.edit', ['product' => $own->id]));
    }

    public function toggle(StoreToggleRequest $request, int $product): JsonResponse
    {
        $own = $this->own->find($product);
        $this->authorizeForUser($request->user('vendor'), 'update', $own);
        $this->own->setActive($own, $request->value());

        return JsonResponder::success((string) __('catalog::vendor.products.active_saved'));
    }

    public function stock(OwnStockRequest $request, int $product): JsonResponse
    {
        $own = $this->own->find($product);
        $this->authorizeForUser($request->user('vendor'), 'update', $own);
        $saved = $this->stock->updateInventory($own, $request->toData());

        return JsonResponder::success((string) __('catalog::vendor.own.stock_saved'), [
            'stock' => $saved->stock,
            'min_stock' => $saved->min_stock,
            'manage_stock' => $saved->manage_stock,
            'low_stock' => $this->stock->isLow($saved),
        ]);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $own = $this->own->find($product);
        $this->authorizeForUser($request->user('vendor'), 'delete', $own);
        $this->own->delete($own);

        return JsonResponder::success((string) __('catalog::vendor.own.deleted'));
    }

    /**
     * @return array{statusOptions: array<int|string, string>, stockOptions: array<string, string>, sortOptions: array<string, string>}
     */
    private function filterOptions(): array
    {
        $options = $this->stock->options();

        return ['statusOptions' => StoreProductFilter::options(), 'stockOptions' => $options['stock'], 'sortOptions' => $options['sort']];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(StoreProduct $product, StoreCatalogService $catalog, CountryService $countries): array
    {
        $tenant = tenant();
        $selling = $tenant instanceof Tenant ? array_map('intval', $tenant->selling_country_ids ?? []) : [];

        return [
            'product' => $product,
            'categoryOptions' => $catalog->categoryOptions(),
            'storeCategoryOptions' => $this->taxonomy->ownCategoryOptions(),
            'countries' => $selling === [] ? collect() : $countries->active($selling)->values(),
        ];
    }
}
