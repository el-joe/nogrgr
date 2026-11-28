{{--
    Elora phone category menu: the Essence category menu (navbar 1:20989 — category column with
    the accent active tab, grey sub-category column) in a start-side drawer, opened by the phone
    header's "menu" button (data-sheet-open="elo-cat-drawer"; the link keeps href=/categories for
    no-JS). Every Elora variant uses it; only the palette comes from the variant tokens.
    Shared motion sheet: scrim, scroll lock, focus trap, Esc / scrim / close button / back,
    start-side slide mirrored in RTL. Tapping a category shows its sub-categories in the grey
    column (tabs, catalog/ui.js), like the desktop menu.
--}}
@php
    $menu = app(\App\Modules\Storefront\Services\Catalog\CategoryCatalog::class)->menu();
@endphp
<div class="mo-sheet lg:hidden" id="elo-cat-drawer" data-sheet data-sheet-mode="side" role="dialog" aria-modal="true" aria-labelledby="elo-cat-drawer-title" hidden>
    <div class="mo-sheet-scrim" data-sheet-close></div>
    <div class="mo-sheet-panel mo-side-panel elo-mdrawer">
        <div class="elo-mdrawer-head">
            <h2 id="elo-cat-drawer-title">{{ __st('shell.nav.categories') }}</h2>
            <button type="button" data-sheet-close class="elo-mdrawer-close" aria-label="{{ __st('shell.close') }}"><x-ui::icon name="x" :size="22" /></button>
        </div>
        @if ($menu === [])
            <p class="grid flex-1 place-items-center px-6 text-center text-sm text-sf-muted">{{ __st('catalog.categories.empty_body') }}</p>
        @else
            <div class="elo-mdrawer-body" data-simple-tabs>
                <ul class="elo-mega-list elo-mdrawer-list" role="tablist" aria-orientation="vertical" aria-label="{{ __st('shell.nav.categories') }}">
                    @foreach ($menu as $index => $node)
                        <li role="presentation">
                            <button type="button" role="tab" id="elo-drw-tab-{{ $node['category']->id }}" aria-controls="elo-drw-panel-{{ $node['category']->id }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}" class="elo-mega-tab">
                                <span class="line-clamp-2 text-start" dir="auto">{{ $node['category']->name }}</span><x-ui::icon name="chevron-right" :size="18" class="shrink-0 rtl:-scale-x-100" />
                            </button>
                        </li>
                    @endforeach
                </ul>
                @foreach ($menu as $index => $node)
                    <div id="elo-drw-panel-{{ $node['category']->id }}" role="tabpanel" aria-labelledby="elo-drw-tab-{{ $node['category']->id }}" class="elo-mega-panel elo-mdrawer-panel" @if ($index !== 0) hidden @endif>
                        <a href="{{ route('storefront.category', $node['category']->slug) }}" class="font-medium text-elo-primary" dir="auto">{{ __st('shell.nav.shop_all', ['category' => $node['category']->name]) }}</a>
                        @foreach ($node['children'] as $child)
                            <a href="{{ route('storefront.category', $child->slug) }}" dir="auto">{{ $child->name }}</a>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @if (Route::has('storefront.categories.index'))
                <a href="{{ route('storefront.categories.index') }}" class="elo-mdrawer-all">{{ __st('catalog.categories.title') }}<x-ui::icon name="arrow-right" :size="16" class="rtl:-scale-x-100" /></a>
            @endif
        @endif
    </div>
</div>
