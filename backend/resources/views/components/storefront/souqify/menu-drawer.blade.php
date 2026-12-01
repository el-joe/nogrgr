{{--
    Souqify phone category menu: the "Shop By Categories" menu of the desktop navbar (1:81294) in
    a start-side drawer, opened by the phone home header's menu button (data-sheet-open; the link
    keeps href=/categories for no-JS), with the Elora drawer's behaviour. Shared motion sheet:
    scrim, scroll lock, focus trap, Esc / back, start-side slide mirrored in RTL; tapping a
    category shows its sub-categories (tabs, catalog/ui.js).
--}}
@php
    $menu = app(\App\Modules\Storefront\Services\Catalog\CategoryCatalog::class)->menu();
@endphp
<div class="mo-sheet lg:hidden" id="sq-cat-drawer" data-sheet data-sheet-mode="side" role="dialog" aria-modal="true" aria-labelledby="sq-cat-drawer-title" hidden>
    <div class="mo-sheet-scrim" data-sheet-close></div>
    <div class="mo-sheet-panel mo-side-panel sq-mdrawer">
        <div class="sq-mdrawer-head">
            <h2 id="sq-cat-drawer-title">{{ __st('shell.nav.categories') }}</h2>
            <button type="button" data-sheet-close class="sq-mdrawer-close mo-press" aria-label="{{ __st('shell.close') }}"><x-ui::icon name="x" :size="22" /></button>
        </div>
        @if ($menu === [])
            <p class="grid flex-1 place-items-center px-6 text-center text-sm text-sf-muted">{{ __st('catalog.categories.empty_body') }}</p>
        @else
            <div class="sq-mdrawer-body" data-simple-tabs>
                <ul class="sq-mdrawer-list" role="tablist" aria-orientation="vertical" aria-label="{{ __st('shell.nav.categories') }}">
                    @foreach ($menu as $index => $node)
                        <li role="presentation">
                            <button type="button" role="tab" id="sq-drw-tab-{{ $node['category']->id }}" aria-controls="sq-drw-panel-{{ $node['category']->id }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}" class="sq-mega-tab w-full">
                                <span class="line-clamp-2 text-start" dir="auto">{{ $node['category']->name }}</span><x-ui::icon name="chevron-right" :size="16" class="shrink-0 rtl:-scale-x-100" />
                            </button>
                        </li>
                    @endforeach
                </ul>
                @foreach ($menu as $index => $node)
                    <div id="sq-drw-panel-{{ $node['category']->id }}" role="tabpanel" aria-labelledby="sq-drw-tab-{{ $node['category']->id }}" class="sq-mdrawer-panel" @if ($index !== 0) hidden @endif>
                        <a href="{{ route('storefront.category', $node['category']->slug) }}" class="font-medium text-sf-accent" dir="auto">{{ __st('shell.nav.shop_all', ['category' => $node['category']->name]) }}</a>
                        @foreach ($node['children'] as $child)
                            <a href="{{ route('storefront.category', $child->slug) }}" dir="auto">{{ $child->name }}</a>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @if (Route::has('storefront.categories.index'))
                <a href="{{ route('storefront.categories.index') }}" class="sq-mdrawer-all">{{ __st('catalog.categories.title') }}<x-ui::icon name="arrow-right" :size="16" class="rtl:-scale-x-100" /></a>
            @endif
        @endif
    </div>
</div>
