{{--
    Account shell (Figma Storefront additions §5–8): breadcrumb, customer card + side
    navigation on desktop, pill tabs under the app bar on phones. Only links whose
    routes exist are rendered (orders, returns, wishlist appear when they ship).
    <x-sf::account.layout :title="…" active="profile"> <x-slot:actions>…</x-slot:actions> … </x-sf::account.layout>
    <x-slot:header> replaces the desktop h1 row (order / return details: number + badge + tabs).
    :crumb overrides the last breadcrumb (defaults to the title).
--}}
@props(['title', 'active' => null, 'page' => null, 'crumb' => null, 'seo' => null, 'back' => null])
@php
    $customer = auth('customer')->user();
    $links = collect([
        'orders' => ['route' => 'storefront.orders.index', 'icon' => 'cart', 'label' => 'account.nav.orders'],
        'returns' => ['route' => 'storefront.returns.index', 'icon' => 'return', 'label' => 'account.nav.returns'],
        'wishlist' => ['route' => 'storefront.favorites', 'icon' => 'star', 'label' => 'account.nav.wishlist'],
        'support' => ['route' => 'storefront.support.index', 'icon' => 'lifebuoy', 'label' => 'support.tickets.nav'],
        'addresses' => ['route' => 'storefront.account.addresses', 'icon' => 'map', 'label' => 'identity::account.nav.addresses'],
        'profile' => ['route' => 'storefront.account.profile', 'icon' => 'users', 'label' => 'identity::account.nav.profile'],
        'reviews' => ['route' => 'storefront.account.reviews', 'icon' => 'message', 'label' => 'menu.nav.reviews'],
        'credit' => ['route' => 'storefront.account.credit', 'icon' => 'credit-card', 'label' => 'menu.nav.credit'],
        'coupons' => ['route' => 'storefront.account.coupons', 'icon' => 'percent', 'label' => 'menu.nav.coupons'],
        'history' => ['route' => 'storefront.account.history', 'icon' => 'clock', 'label' => 'menu.nav.history'],
        'payments' => ['route' => 'storefront.account.payment-methods', 'icon' => 'wallet', 'label' => 'menu.nav.payments'],
        'inbox' => ['route' => 'storefront.account.inbox', 'icon' => 'bell', 'label' => 'account.nav.inbox'],
        'notifications' => ['route' => 'storefront.account.notifications', 'icon' => 'settings', 'label' => 'identity::account.nav.notifications'],
    ])->filter(fn ($link) => Route::has($link['route']));
    $home = Route::has('storefront.home') ? route('storefront.home') : null;
    $accountHome = Route::has('storefront.account.profile') ? route('storefront.account.profile') : null;
@endphp
@if (\App\Modules\Storefront\Support\StorefrontTheme::family() === 'souqify')
{{-- Souqify family: the account shell of its order pages (x-sf::souqify.inner.account.layout). --}}
<x-sf::souqify.inner.account.layout :title="$title" :section="$active" :current="$crumb ?? $title" :trail="$accountHome && $active !== 'profile' ? [[__('identity::account.nav.label'), $accountHome]] : []" :page="$page" :seo="$seo" :back="$back" :header="$header ?? null" :actions="$actions ?? null">{{ $slot }}</x-sf::souqify.inner.account.layout>
@elseif (\App\Modules\Storefront\Support\StorefrontTheme::family() === 'elora')
{{-- Elora family: the client's own account design, same links and blocks (x-sf::elora.account.layout). --}}
<x-sf::elora.account.layout :title="$title" :active="$active" :page="$page" :crumb="$crumb" :seo="$seo" :back="$back" :header="$header ?? null" :actions="$actions ?? null">{{ $slot }}</x-sf::elora.account.layout>
@else
<x-sf::layout :title="$title" :mobile-title="$title" :back="$back ?? $home" nav="account" :page="$page" :seo="$seo">
    <div class="eco-acct mx-auto max-w-[1280px] px-4 pb-16 pt-4 sm:px-6 lg:pb-20 lg:pt-8" data-sf-account>
        <nav aria-label="{{ __st('shell.breadcrumb') }}" class="eco-acct-crumb mb-6 hidden text-sf-muted lg:block">
            <ol class="flex items-center gap-2">
                @if ($home)<li><a href="{{ $home }}" class="hover:text-sf-ink">{{ __st('shell.home') }}</a></li><li aria-hidden="true"><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>@endif
                <li aria-current="page" class="text-sf-ink">{{ $crumb ?? $title }}</li>
            </ol>
        </nav>

        @if ($active === 'profile')
            {{-- Phone account hub (Figma m 1:3670): the profile page opens with the link list in one white card; the pill tabs return on the other pages. --}}
            <nav aria-label="{{ __('identity::account.nav.label') }}" class="eco-acct-hub mb-4 grid lg:hidden" data-account-tabs>
                @foreach ($links as $key => $link)
                    <a href="{{ route($link['route']) }}" @if ($active === $key) aria-current="page" @endif><x-sf::ecommet.account-icon :name="$link['icon']" :size="22" />{{ __st($link['label']) }}</a>
                @endforeach
            </nav>
        @else
        <nav aria-label="{{ __('identity::account.nav.label') }}" class="-mx-4 mb-4 flex snap-x gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] lg:hidden" data-account-tabs>
            @foreach ($links as $key => $link)
                <a href="{{ route($link['route']) }}" class="sf-pill-tab" @if ($active === $key) aria-current="page" @endif>{{ __st($link['label']) }}</a>
            @endforeach
        </nav>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[201px_minmax(0,1fr)] lg:gap-10">
            <aside class="hidden content-start gap-3 lg:grid" aria-label="{{ __('identity::account.nav.label') }}">
                <nav class="eco-acct-nav grid gap-4">
                    @foreach ($links as $key => $link)
                        <a href="{{ route($link['route']) }}" class="sf-account-link" @if ($active === $key) aria-current="page" @endif><x-sf::ecommet.account-icon :name="$link['icon']" :size="20" />{{ __st($link['label']) }}</a>
                    @endforeach
                    <form method="POST" action="{{ route('storefront.account.logout') }}">
                        @csrf
                        <button type="submit" class="sf-account-link w-full text-sf-danger"><x-ui::icon name="log-out" :size="18" />{{ __('identity::auth.logout') }}</button>
                    </form>
                </nav>
            </aside>

            <div class="grid min-w-0 content-start gap-5" data-reveal="fade-up">
                @isset($header)
                    {{ $header }}
                @else
                    <h1 class="sr-only">{{ $title }}</h1>
                    @if (trim((string) ($actions ?? '')) !== '')
                        <div class="flex flex-wrap items-center justify-end gap-3">{{ $actions }}</div>
                    @endif
                @endisset
                @if (session('status'))
                    <x-sf::alert tone="success">{{ session('status') }}</x-sf::alert>
                @endif
                @if ($customer && $customer->email_verified_at === null && Route::has('storefront.account.verification'))
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-sf-warning-bg px-3 py-2.5 text-sm text-sf-ink" data-verify-banner>
                        <x-ui::icon name="mail" :size="18" class="shrink-0 text-sf-warning" />
                        <p class="flex-1">{{ __st('auth.verify_banner') }}</p>
                        <a href="{{ route('storefront.account.verification', ['redirect' => request()->fullUrl()]) }}" class="sf-link text-sm">{{ __st('auth.verify_now') }}</a>
                    </div>
                @endif
                {{ $slot }}
                <form method="POST" action="{{ route('storefront.account.logout') }}" class="lg:hidden">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-danger-outline w-full"><x-ui::icon name="log-out" :size="18" />{{ __('identity::auth.logout') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-sf::layout>
@endif
