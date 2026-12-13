<?php

namespace App\Modules\Storefront\Http\Controllers\Vendor;

use App\Modules\Catalog\Services\Vendor\StoreTaxonomyPageService;
use App\Modules\Catalog\Support\CatalogLocales;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Http\Requests\Vendor\MenuColumnRequest;
use App\Modules\Storefront\Http\Requests\Vendor\ReorderMenuColumnsRequest;
use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Services\Menus\StoreMenuService;
use App\Modules\Storefront\Services\StoreThemeService;
use App\Shared\Http\Concerns\RendersRemoteModals;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use App\Shared\Http\RemoteModalPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vendor › Store design › Menus: the header nav links, the footer columns (add / rename /
 * drag to sort / delete) with their links, and the footer bottom bar; "Restore the theme
 * footer" seeds the theme's default footer again. Links: MenuLinkController.
 */
class MenuController extends Controller
{
    use RendersRemoteModals;

    public function __construct(
        private readonly StoreMenuService $menus,
        private readonly CatalogLocales $locales,
    ) {}

    public function index(Request $request): View
    {
        $staff = $request->user('vendor');
        $this->authorizeForUser($staff, 'viewAny', StoreMenuColumn::class);
        $this->menus->ensureDefaults();

        return view('storefront::vendor.menus.index', [
            'canManage' => $staff->can('create', StoreMenuColumn::class),
            'columns' => $this->menus->footerColumns(),
            'headerLinks' => $this->menus->links(MenuLinkPlacement::Header),
            'legalLinks' => $this->menus->links(MenuLinkPlacement::Legal),
            'targets' => $this->menus->targetOptions(),
            'theme' => app(StoreThemeService::class)->resolveBuiltIn(null),
            'limits' => ['header' => StoreMenuService::MAX_HEADER_LINKS, 'column' => StoreMenuService::MAX_COLUMN_LINKS, 'legal' => StoreMenuService::MAX_LEGAL_LINKS, 'columns' => StoreMenuService::MAX_COLUMNS],
        ]);
    }

    public function createColumn(Request $request): View
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuColumn::class);

        return $this->columnForm($request, new StoreMenuColumn);
    }

    public function storeColumn(MenuColumnRequest $request): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuColumn::class);
        $column = $this->menus->createColumn($request->toData());

        return JsonResponder::created(__('content::store_menus.columns.created', ['title' => (string) $column->title]), redirect: $this->back());
    }

    public function editColumn(Request $request, int $column): View
    {
        $row = $this->menus->findColumn($column);
        $this->authorizeForUser($request->user('vendor'), 'update', $row);

        return $this->columnForm($request, $row);
    }

    public function updateColumn(MenuColumnRequest $request, int $column): JsonResponse
    {
        $row = $this->menus->findColumn($column);
        $this->authorizeForUser($request->user('vendor'), 'update', $row);
        $row = $this->menus->updateColumn($row, $request->toData());

        return JsonResponder::success(__('content::store_menus.columns.updated', ['title' => (string) $row->title]), redirect: $this->back());
    }

    public function sortColumns(ReorderMenuColumnsRequest $request): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuColumn::class);
        $this->menus->reorderColumns($request->ids());

        return JsonResponder::success(__('content::store_menus.columns.sorted'));
    }

    public function destroyColumn(Request $request, int $column): JsonResponse
    {
        $row = $this->menus->findColumn($column);
        $this->authorizeForUser($request->user('vendor'), 'delete', $row);
        $title = (string) $row->title;
        $this->menus->deleteColumn($row);

        return JsonResponder::success(__('content::store_menus.columns.deleted', ['title' => $title]), redirect: $this->back());
    }

    public function reset(Request $request): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuColumn::class);
        $this->menus->resetFooter();

        return JsonResponder::success(__('content::store_menus.reset.done'), redirect: $this->back());
    }

    /**
     * Select2 source of the link form's product picker (store products by name / SKU).
     */
    public function products(Request $request, StoreTaxonomyPageService $taxonomy): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuLink::class);
        $term = $request->query('q', $request->query('search'));

        return response()->json($taxonomy->searchProducts(is_string($term) ? mb_substr($term, 0, 100) : null, max(1, (int) $request->query('page', 1))));
    }

    private function columnForm(Request $request, StoreMenuColumn $column): View
    {
        $title = __($column->exists ? 'content::store_menus.columns.edit_title' : 'content::store_menus.columns.create_title');

        return $this->remoteModal($request, 'storefront::vendor.menus._column-form', [
            'column' => $column,
            'title' => $title,
            'locales' => $this->locales->all(),
        ], new RemoteModalPage(
            surface: 'vendor',
            title: $title,
            backUrl: $this->back(),
            pageModule: 'vendor-menus',
            formId: 'menus-form',
            submitLabel: __('content::store_menus.save'),
            breadcrumbs: [__('navigation.vendor.store_design') => null, __('content::store_menus.title') => $this->back(), $title => null],
        ));
    }

    private function back(): string
    {
        return vendor_route('store.menus.index');
    }
}
