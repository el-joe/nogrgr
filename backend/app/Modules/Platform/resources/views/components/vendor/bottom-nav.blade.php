{{--
    Vendor phone bottom nav — client "Nav bar mobile" 12:11131 (instance 12:23812):
    375 × 90, 16 px gutter, gap 12; white pill r80 (72 h) with Dashboard / Analytics /
    Appearance / Finance (24 icon + 10 px label, active = #FD6F04 blob 70 × 64 r102) and
    the black 72 px "Store" button (opens the storefront). Below 1024 only; each entry
    needs its route + permission, Finance links to the first finance page the member may open.
--}}
@props(['storeUrl' => null, 'user' => null])
@php
    $panel = app(\App\Shared\Navigation\PanelShell::class);
    $isActive = fn (string ...$patterns): bool => \App\Shared\Routing\VendorPanel::routeIs(request(), ...$patterns);
    $can = fn (string $permission): bool => $user !== null && method_exists($user, 'can') && $user->can($permission);
    $first = function (array $candidates) use ($panel, $can): ?string {
        foreach ($candidates as [$route, $permission]) {
            if ($can($permission) && ($url = $panel->url('vendor', $route)) !== null) {
                return $url;
            }
        }

        return null;
    };

    $items = array_values(array_filter([
        ['icon' => 'tp-dashboard', 'label' => __('navigation.vendor.dashboard'), 'url' => $first([['dashboard', 'dashboard.view']]), 'active' => $isActive('vendor.dashboard', 'vendor.onboarding*')],
        ['icon' => 'tp-analytics', 'label' => __('navigation.vendor.analytics'), 'url' => $first([['analytics', 'analytics.view']]), 'active' => $isActive('vendor.analytics*')],
        ['icon' => 'tp-shapes', 'label' => __('navigation.vendor.appearance_short'), 'url' => $first([['store.appearance', 'store.appearance.view']]), 'active' => $isActive('vendor.store.appearance*')],
        ['icon' => 'tp-coins', 'label' => __('navigation.vendor.finance'), 'url' => $first([
            ['finance.subscription', 'finance.subscription.view'],
            ['finance.invoices.index', 'finance.invoices.view'],
            ['finance.settlements.index', 'finance.settlements.view'],
            ['finance.payouts.index', 'finance.payouts.view'],
            ['finance.purchases.index', 'finance.purchases.view'],
        ]), 'active' => $isActive('vendor.finance.*')],
    ], fn (array $item): bool => $item['url'] !== null));
@endphp
@if ($items !== [] || $storeUrl)
    <nav class="vnd-bnav lg:hidden" aria-label="{{ __('navigation.vendor.bottom_nav') }}">
        @if ($items !== [])
            <ul class="vnd-bnav-pill" role="list">
                @foreach ($items as $item)
                    <li class="min-w-0 flex-1">
                        <a href="{{ $item['url'] }}" @class(['vnd-bnav-item', 'is-active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
                            <x-ui::icon :name="$item['icon']" :size="24" />
                            <span class="vnd-bnav-label">{{ $item['label'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($storeUrl)
            <a href="{{ $storeUrl }}" target="_blank" rel="noopener" class="vnd-bnav-store">
                <x-ui::icon name="tp-store" :size="28" />
                <span>{{ __('navigation.vendor.store_short') }}</span>
            </a>
        @endif
    </nav>
@endif
