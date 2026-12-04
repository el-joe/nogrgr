{{--
    Souqify navbar (Figma 1:81294 / instance 1:73211).
    Desktop: #101010 utility strip — order tracking + shop links at the start, delivery place,
    currency and language (preferences panel) at the end; white bar — store logo in the
    variant accent, "Shop By Categories" button (category mega menu incl. store-own
    categories), grey search box with an "All Category" scope (cat[] filter) + autocomplete,
    Cart (count pill, mini cart) and ACCOUNT.
    Phone home (m 1:77852 …): accent gradient header — categories menu, logo, round cart,
    white search pill. Fresh (v2, m 1:78208): logo at the start, menu at the end (the cart is in
    the tab bar), the pill overlapping the hero below. Style (v6, m 1:79693): the same on white —
    accent logo, the Figma accent menu lines, the bordered pill overlapping the hero. Kids (v5, m 1:79267): account block,
    accent search / cart icons, category tabs. Home (v4) and Kids show the shared account block (x-sf::account-chip,
    client item 12) where they used to greet; every phone bar has language + notifications bell (item 13, shell spec
    section 4). Other phone pages: compact logo + search + cart bar, or the "‹ Title" app bar when $mobileTitle is set.
--}}
@props(['mobileTitle' => null, 'back' => null])
@php
    $menu = app(\App\Modules\Storefront\Services\Catalog\CategoryCatalog::class)->menu();
    $context = app(\App\Modules\Storefront\Services\StorefrontContext::class);
    $customer = auth('customer')->user();
    $home = request()->routeIs('storefront.home');
    /* The phone theme bar of the variant (with its search) also heads the product page (shell spec, section 3). */
    $themeBar = $home || request()->routeIs('storefront.product');
    $account = $customer ? (Route::has('storefront.account.profile') ? route('storefront.account.profile') : null) : (Route::has('storefront.account.login') ? route('storefront.account.login') : null);
    $country = $context->country();
    $fresh = $context->theme()->variant === 2;
    /* Souqify Tech phone head (m 1:78600): patterned teal band, store name + round cart, then the category tabs (1:78634). */
    $tech = $context->theme()->variant === 3;
    /* Souqify Home phone head (m 1:78958): avatar, greeting + delivery place (preferences), round accent cart; the search pill overlaps the hero. */
    $greet = $context->theme()->variant === 4;
    /* Souqify Kids phone head (m 1:79289): avatar, greeting + delivery place, the accent search + cart line icons, then the category tabs (1:79300). */
    $kids = $context->theme()->variant === 5;
    /* Souqify Style phone head (m 1:79693): white, accent logo at the start, the Figma menu lines at the end, the pill overlapping the hero. */
    $style = $context->theme()->variant === 6;
@endphp
<header data-sticky-header class="sq-header sticky top-0 z-40 bg-white max-lg:static">
    <div class="hidden lg:block">
        <div class="bg-sf-topbar text-[#d1d5dc]">
            <div class="mx-auto flex h-10 max-w-[1440px] items-center justify-between gap-4 px-8 text-xs tracking-[0.5px]">
                <nav class="flex items-center gap-4" aria-label="{{ __st('souqify.header.quick_links') }}">
                    @if (Route::has('storefront.orders.index'))
                        <a href="{{ route('storefront.orders.index') }}" class="inline-flex items-center gap-1 hover:text-white"><span class="sq-ico sq-ico-h-tracking" aria-hidden="true"></span>{{ __st('souqify.header.order_tracking') }}</a>
                    @endif
                    @if (Route::has('storefront.categories.index'))
                        <a href="{{ route('storefront.categories.index') }}" class="inline-flex items-center gap-1 hover:text-white"><span class="sq-ico sq-ico-h-shop" aria-hidden="true"></span>{{ __st('souqify.header.shop') }}</a>
                    @endif
                    @if (Route::has('storefront.offers'))
                        <a href="{{ route('storefront.offers') }}" class="inline-flex items-center gap-1 hover:text-white"><x-ui::icon name="percent" :size="11" class="text-sf-accent" />{{ __st('souqify.header.offers') }}</a>
                    @endif
                </nav>
                <div class="flex items-center gap-4">
                    @if ($country)
                        <button type="button" data-sheet-open="sf-preferences" class="inline-flex items-center gap-1 text-white" aria-haspopup="dialog"><span class="sq-ico sq-ico-h-truck" aria-hidden="true"></span>{{ __st('souqify.header.deliver_to', ['place' => $country->name]) }}</button>
                    @endif
                    <button type="button" data-sheet-open="sf-preferences" class="inline-flex items-center gap-1 hover:text-white" aria-haspopup="dialog" aria-label="{{ __st('shell.preferences.open', ['language' => strtoupper(app()->getLocale()), 'currency' => $context->currencyCode()]) }}">{{ $context->currencyCode() }}<span class="sq-ico sq-ico-h-chevron-small" aria-hidden="true"></span></button>
                    <button type="button" data-sheet-open="sf-preferences" class="inline-flex items-center gap-1 hover:text-white" aria-haspopup="dialog"><span class="sq-ico sq-ico-h-globe" aria-hidden="true"></span>{{ app()->getLocale() === 'ar' ? 'العربية' : 'English' }}<span class="sq-ico sq-ico-h-chevron-small" aria-hidden="true"></span></button>
                </div>
            </div>
        </div>
        <div class="sq-header-bar relative mx-auto flex h-[94px] max-w-[1440px] items-center gap-8 px-8" data-sq-menu>
            <x-sf::logo tone="accent" size="lg" class="sq-logo" data-header-shrink />
            <div class="flex min-w-0 flex-1 items-center gap-2">
                @if ($menu !== [])
                    <button type="button" class="sq-hcat-btn mo-press" aria-expanded="false" aria-controls="sq-mega" data-sq-menu-toggle>
                        <span class="sq-ico sq-ico-h-menu" aria-hidden="true"></span>{{ __st('shell.nav.shop_by_categories') }}<span class="sq-ico sq-ico-h-chevron sq-hcat-btn-caret" aria-hidden="true"></span>
                    </button>
                @endif
                <x-sf::header.search variant="souqify" class="min-w-0 flex-1" />
            </div>
            <div class="flex shrink-0 items-center gap-[38px]">
                <x-sf::header.cart class="sq-header-cart" />
                @if ($account)
                    <a href="{{ $account }}" class="inline-flex items-center gap-2 text-sm uppercase tracking-[0.5px] text-[#4b4b4b] hover:text-sf-accent"><span class="sq-ico sq-ico-h-user" aria-hidden="true"></span><span class="max-w-[140px] truncate">{{ $customer ? $customer->name : __st('shell.account') }}</span></a>
                @endif
            </div>

            @if ($menu !== [])
                <div id="sq-mega" class="sq-mega" data-sq-mega hidden>
                    <div class="flex gap-6 p-4">
                        <ul class="grid w-[220px] shrink-0 content-start gap-0.5" role="tablist" aria-orientation="vertical" aria-label="{{ __st('shell.nav.categories') }}">
                            @foreach ($menu as $index => $node)
                                <li role="presentation">
                                    <a href="{{ route('storefront.category', $node['category']->slug) }}" role="tab" id="sq-mega-tab-{{ $node['category']->id }}" aria-controls="sq-mega-panel-{{ $node['category']->id }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}" class="sq-mega-tab" data-sq-mega-tab>
                                        <span class="truncate">{{ $node['category']->name }}</span><x-ui::icon name="chevron-right" :size="16" class="shrink-0 rtl:-scale-x-100" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        @foreach ($menu as $index => $node)
                            <div id="sq-mega-panel-{{ $node['category']->id }}" role="tabpanel" aria-labelledby="sq-mega-tab-{{ $node['category']->id }}" class="sq-mega-panel" @if ($index !== 0) hidden @endif>
                                <a href="{{ route('storefront.category', $node['category']->slug) }}" class="col-span-full font-medium text-sf-accent">{{ __st('shell.nav.shop_all', ['category' => $node['category']->name]) }}</a>
                                @foreach ($node['children'] as $child)
                                    <a href="{{ route('storefront.category', $child->slug) }}" class="hover:text-sf-accent">{{ $child->name }}</a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="lg:hidden">
        @if ($mobileTitle)
            <x-sf::mobile-bar :title="$mobileTitle" :back="$back" />
        @elseif ($themeBar && ($greet || $kids))
            <div @class(['sq-mobile-head px-4', 'sq-mobile-head-home pb-3 pt-4' => $greet, 'sq-mobile-head-kids pb-1 pt-3' => $kids])>
                <div @class(['flex items-center gap-[7px]', 'mb-3' => $greet])>
                    <x-sf::account-chip class="min-w-0 flex-1">
                        <x-slot:sub>
                            <button type="button" data-sheet-open="sf-preferences" class="sq-mhead-place" aria-haspopup="dialog">
                                <span class="truncate">{{ $country?->name ? __st('elora.mobile.deliver_to', ['place' => $country->name]) : __st('shell.preferences.title') }}</span><span class="sq-ico sq-ico-v4-chevron" aria-hidden="true"></span>
                            </button>
                        </x-slot:sub>
                    </x-sf::account-chip>
                    @if ($kids)
                        {{-- Kids (316:28814): search · cart · language · bell, 24 accent icons, gap 14. --}}
                        <div class="sf-hacts sf-hacts-bare sq-kids-acts">
                            @if (Route::has('storefront.search'))
                                <a href="{{ route('storefront.search') }}" class="sq-mhead-search mo-press" aria-label="{{ __st('shell.search') }}"><span class="sq-ico sq-ico-kids-search" aria-hidden="true"></span></a>
                            @endif
                            <x-sf::header.cart compact class="sq-mhead-cart size-6 justify-center !gap-0" />
                            <x-sf::top-language look="head" />
                            <x-sf::bell look="head" />
                        </div>
                    @else
                        {{-- Home (316:28653 / 316:28733): language · bell · cart, 40 tinted circles. --}}
                        <div class="sf-hacts sf-hacts-tint">
                            <x-sf::top-language look="head" />
                            <x-sf::bell look="head" />
                            <x-sf::header.cart compact class="sq-mhead-cart size-10 justify-center !gap-0 rounded-full" />
                        </div>
                    @endif
                </div>
                @unless ($kids)
                    <x-sf::header.search variant="souqify-mobile" />
                @endunless
            </div>
            @if ($home && $kids && $menu !== [] && Route::has('storefront.categories.index'))
                {{-- Category tabs under the head (m 1:79300): "All" + the top categories, a swipeable rail. --}}
                <nav class="sq-mtabs" aria-label="{{ __st('shell.nav.categories') }}">
                    <div class="swiper" data-rail='{"spaceBetween":0}'>
                        <div class="swiper-wrapper">
                            <a href="{{ route('storefront.categories.index') }}" class="swiper-slide sq-mtab sq-mtab-active">{{ __st('souqify.home.all') }}</a>
                            @foreach ($menu as $node)
                                <a href="{{ route('storefront.category', $node['category']->slug) }}" class="swiper-slide sq-mtab">{{ $node['category']->name }}</a>
                            @endforeach
                        </div>
                    </div>
                </nav>
            @endif
        @elseif ($themeBar)
            <div @class(['sq-mobile-head px-4 pt-4', 'pb-5' => ! $tech, 'pb-3' => $tech, 'sq-mobile-head-fresh' => $fresh, 'sq-mobile-head-tech' => $tech, 'sq-mobile-head-style' => $style])>
                <div class="mb-4 flex items-center gap-3 text-white">
                    @if ($fresh)
                        <x-sf::logo tone="light" size="md" />
                    @elseif ($style)
                        <x-sf::logo tone="accent" size="md" />
                    @endif
                    {{-- Language 38 · bell 38 before the cart / menu at the end (316:28580). --}}
                    @if ($tech)
                        <x-sf::logo tone="light" size="md" />
                        <div @class(['sf-hacts ms-auto', 'sf-hacts-disc'])>
                            <x-sf::top-language look="head" />
                            <x-sf::bell look="head" />
                            <x-sf::header.cart compact tone="light" class="size-10 justify-center !gap-0 rounded-full bg-[#fdfdfd] !text-sf-accent" />
                        </div>
                    @elseif ($fresh || $style)
                        <div @class(['sf-hacts ms-auto', 'sf-hacts-disc' => $fresh, 'sf-hacts-tint' => $style])>
                            <x-sf::top-language look="head" />
                            <x-sf::bell look="head" />
                            @if (Route::has('storefront.categories.index'))
                                <a href="{{ route('storefront.categories.index') }}" data-sheet-open="sq-cat-drawer" aria-haspopup="dialog" class="grid size-9 place-items-center" aria-label="{{ __st('shell.nav.categories') }}"><span @class(['sq-ico', 'sq-ico-h-menu-mobile' => ! $style, 'sq-ico-style-menu' => $style]) aria-hidden="true"></span></a>
                            @endif
                        </div>
                    @elseif (Route::has('storefront.categories.index'))
                        <a href="{{ route('storefront.categories.index') }}" data-sheet-open="sq-cat-drawer" aria-haspopup="dialog" class="grid size-9 place-items-center" aria-label="{{ __st('shell.nav.categories') }}"><span class="sq-ico sq-ico-h-menu-mobile" aria-hidden="true"></span></a>
                    @endif
                    @unless ($fresh || $tech || $style)
                        <x-sf::logo tone="light" size="md" />
                        <div class="sf-hacts sf-hacts-disc ms-auto">
                            <x-sf::top-language look="head" />
                            <x-sf::bell look="head" />
                            <x-sf::header.cart compact tone="light" class="size-10 justify-center !gap-0 rounded-full bg-white !text-sf-accent" />
                        </div>
                    @endunless
                </div>
                <x-sf::header.search variant="souqify-mobile" />
            </div>
            @if ($home && $tech && $menu !== [] && Route::has('storefront.categories.index'))
                {{-- Category tabs under the search pill (m 1:78634): "All" + the top categories, a swipeable rail. --}}
                <nav class="sq-mtabs" aria-label="{{ __st('shell.nav.categories') }}">
                    <div class="swiper" data-rail='{"spaceBetween":0}'>
                        <div class="swiper-wrapper">
                            <a href="{{ route('storefront.categories.index') }}" class="swiper-slide sq-mtab sq-mtab-active">{{ __st('souqify.home.all') }}</a>
                            @foreach ($menu as $node)
                                <a href="{{ route('storefront.category', $node['category']->slug) }}" class="swiper-slide sq-mtab">{{ $node['category']->name }}</a>
                            @endforeach
                        </div>
                    </div>
                </nav>
            @endif
        @else
            <div class="flex h-14 items-center gap-3 border-b border-sf-border bg-white px-4">
                <x-sf::logo tone="accent" size="sm" />
                <x-sf::header.search variant="souqify-mobile" class="min-w-0 flex-1 [&_.sq-search-pill]:h-9 [&_.sq-search-pill]:bg-[#f1f1f1] [&_.sq-search-pill]:shadow-none" />
                <x-sf::top-language look="head" class="sf-hbtn-plain" />
                <x-sf::bell look="head" class="sf-hbtn-plain" />
                <x-sf::header.cart compact />
            </div>
        @endif
    </div>
</header>
@if ($themeBar && ! $mobileTitle)
    <x-sf::souqify.menu-drawer />
@endif
<x-sf::preferences />
