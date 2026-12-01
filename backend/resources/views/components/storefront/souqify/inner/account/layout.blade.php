{{--
    Souqify account shell of the order pages (1:75734, 1:75862, 1:75976, 1:76132): the side bar
    (customer card with "edit", "My Orders" statuses, "Settings" links and log out, as the Elora
    account) beside breadcrumbs + title; phones and tablets show the "‹ Title" app bar instead.
    $trail: [label, url] pairs between Home and the current page; $orderTab marks a status.
    $appbar: the page draws its own heading and phone app bar (order details).
--}}
@props(['title', 'current' => null, 'trail' => [], 'page' => null, 'seo' => null, 'back' => null, 'orderTab' => null, 'appbar' => false])
@php
    $customer = auth('customer')->user();
    $has = static fn (string $route): bool => \Illuminate\Support\Facades\Route::has($route);
    $settings = collect([
        'storefront.account.profile' => 'elora_pages.account.personal',
        'storefront.account.addresses' => 'elora_pages.account.addresses',
        'storefront.returns.index' => 'elora_pages.account.returns',
        'storefront.favorites' => 'elora_pages.account.wishlist',
        'storefront.account.notifications' => 'elora_pages.account.notifications',
        'storefront.support.index' => 'elora_pages.account.help',
    ])->filter(static fn (string $label, string $route): bool => $has($route));
    $profile = $has('storefront.account.profile') ? route('storefront.account.profile') : null;
@endphp
<x-sf::layout :title="$title" :mobile-title="$appbar ? null : $title" :back="$back" nav="orders" :page="$page" :seo="$seo">
    <div class="sqa-shell" data-sf-account>
        <aside class="sqa-side" aria-label="{{ __('identity::account.nav.label') }}">
            @if ($customer)
                <div class="sqa-box sqa-user">
                    <p class="sqa-user-name" dir="auto">{{ $customer->name }}</p>
                    <p class="sqa-user-mail" dir="ltr">{{ $customer->email }}</p>
                    @if ($profile)<a href="{{ $profile }}" class="sqa-user-edit mo-press">{{ __st('souqify_pages.orders.edit') }}</a>@endif
                </div>
            @endif
            <nav class="sqa-box sqa-menu" aria-labelledby="sqa-orders-title">
                <p class="sqa-menu-title" id="sqa-orders-title"><a href="{{ route('storefront.orders.index') }}">{{ __st('elora_pages.account.my_orders') }}</a></p>
                <ul>
                    @foreach (array_keys(\App\Modules\Storefront\Services\Account\AccountOrderPages::TABS) as $key)
                        <li><a href="{{ route('storefront.orders.index', $key === 'all' ? [] : ['status' => $key]) }}" @if ($orderTab === $key) aria-current="page" @endif>{{ __st('orders.tabs.'.$key) }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <nav class="sqa-box sqa-menu" aria-labelledby="sqa-settings-title">
                <p class="sqa-menu-title" id="sqa-settings-title">{{ __st('souqify_pages.orders.settings') }}</p>
                <ul>
                    @foreach ($settings as $route => $label)
                        <li><a href="{{ route($route) }}">{{ __st($label) }}</a></li>
                    @endforeach
                    <li>
                        <form method="POST" action="{{ route('storefront.account.logout') }}">
                            @csrf
                            <button type="submit" class="sqa-logout">{{ __('identity::auth.logout') }}</button>
                        </form>
                    </li>
                </ul>
            </nav>
        </aside>

        <div class="sqa-main">
            @unless ($appbar)
                <x-sf::souqify.inner.account.head :title="$title" :current="$current ?? $title" :trail="$trail">
                    {{ $actions ?? '' }}
                </x-sf::souqify.inner.account.head>
            @endunless
            @if (session('status'))
                <x-sf::alert tone="success">{{ session('status') }}</x-sf::alert>
            @endif
            @if ($customer && $customer->email_verified_at === null && $has('storefront.account.verification'))
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-sf-warning-bg px-3 py-2.5 text-sm text-sf-ink" data-verify-banner>
                    <x-ui::icon name="mail" :size="18" class="shrink-0 text-sf-warning" />
                    <p class="flex-1">{{ __st('auth.verify_banner') }}</p>
                    <a href="{{ route('storefront.account.verification', ['redirect' => request()->fullUrl()]) }}" class="sf-link text-sm">{{ __st('auth.verify_now') }}</a>
                </div>
            @endif
            {{ $slot }}
        </div>
    </div>
</x-sf::layout>
