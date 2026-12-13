<?php

namespace App\Modules\Storefront\Http\Controllers\Vendor;

use App\Modules\Catalog\Support\CatalogLocales;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Http\Requests\Vendor\MenuLinkRequest;
use App\Modules\Storefront\Http\Requests\Vendor\ReorderMenuLinksRequest;
use App\Modules\Storefront\Http\Requests\Vendor\ToggleActiveRequest;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Services\Menus\StoreMenuService;
use App\Shared\Http\Concerns\RendersRemoteModals;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use App\Shared\Http\RemoteModalPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vendor › Store design › Menus › links: header nav, footer column and bottom-bar links —
 * add / edit in a modal (target: page, category, product, built-in page, custom URL), on /
 * off, drag to sort (also between footer columns), delete.
 */
class MenuLinkController extends Controller
{
    use RendersRemoteModals;

    public function __construct(
        private readonly StoreMenuService $menus,
        private readonly CatalogLocales $locales,
    ) {}

    public function create(Request $request): View
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuLink::class);
        $placement = MenuLinkPlacement::tryFrom((string) $request->query('placement')) ?? MenuLinkPlacement::Header;
        $column = $placement === MenuLinkPlacement::Footer ? ((int) $request->query('column') ?: $this->menus->footerColumns()->first()?->id) : null;

        return $this->form($request, new StoreMenuLink(['placement' => $placement, 'column_id' => $column, 'is_active' => true, 'target_type' => MenuLinkTarget::Page]));
    }

    public function store(MenuLinkRequest $request): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuLink::class);
        $link = $this->menus->createLink($request->toData());

        return JsonResponder::created(__('content::store_menus.links.created'), ['id' => $link->id], redirect: $this->back());
    }

    public function edit(Request $request, int $link): View
    {
        $row = $this->menus->findLink($link);
        $this->authorizeForUser($request->user('vendor'), 'update', $row);

        return $this->form($request, $row);
    }

    public function update(MenuLinkRequest $request, int $link): JsonResponse
    {
        $row = $this->menus->findLink($link);
        $this->authorizeForUser($request->user('vendor'), 'update', $row);
        $this->menus->updateLink($row, $request->toData());

        return JsonResponder::success(__('content::store_menus.links.updated'), redirect: $this->back());
    }

    public function toggle(ToggleActiveRequest $request, int $link): JsonResponse
    {
        $row = $this->menus->findLink($link);
        $this->authorizeForUser($request->user('vendor'), 'update', $row);
        $this->menus->setLinkActive($row, $request->value());

        return JsonResponder::success(__($request->value() ? 'content::store_menus.links.shown' : 'content::store_menus.links.hidden'));
    }

    public function sort(ReorderMenuLinksRequest $request): JsonResponse
    {
        $this->authorizeForUser($request->user('vendor'), 'create', StoreMenuLink::class);
        $this->menus->reorderLinks($request->placement(), $request->ids(), $request->columnId());

        return JsonResponder::success(__('content::store_menus.links.sorted'));
    }

    public function destroy(Request $request, int $link): JsonResponse
    {
        $row = $this->menus->findLink($link);
        $this->authorizeForUser($request->user('vendor'), 'delete', $row);
        $this->menus->deleteLink($row);

        return JsonResponder::success(__('content::store_menus.links.deleted'), redirect: $this->back());
    }

    private function form(Request $request, StoreMenuLink $link): View
    {
        $title = __($link->exists ? 'content::store_menus.links.edit_title' : 'content::store_menus.links.create_title');

        return $this->remoteModal($request, 'storefront::vendor.menus._link-form', [
            'link' => $link,
            'title' => $title,
            'locales' => $this->locales->all(),
            'columns' => $this->menus->footerColumns()->mapWithKeys(static fn ($column): array => [$column->id => (string) $column->title])->all(),
            'targets' => $this->menus->targetOptions(),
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
