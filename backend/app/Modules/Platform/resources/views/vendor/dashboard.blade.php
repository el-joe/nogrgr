{{--
    Vendor dashboard (Tenant Panel Layout, Dashboard 12:11267 / mobile 12:18171): welcome
    header (Customize store / View store; on phones the title sits in the black header and
    the hero continues it), the store hero — "Your store is full of products" copy with the
    active product count (StoreHealthData) and the "Store Power" ring (setup progress %)
    with the Domain · Payment · Inventory · Profit chips, plus "Complete your store now"
    (12:40689) while setup is below 100 % — the setup progress widget (VEN-008, hideable,
    decision #159), then the permission-aware widgets: "Your store's performance" (009,
    analytics.view), pay the platform (009a), opportunities (009c), new-in (009d), AI ads
    (009e), Build your brand, live store preview (009f), Order a product and the partner
    banner (009b). Rails swipe (Swiper: touch + mouse drag).
--}}
@php
    /** @var \App\Modules\Platform\DTOs\SetupProgressData $progress */
    /** @var \App\Modules\Platform\DTOs\Dashboard\StoreHealthData $health */
    $customizeUrl = \App\Modules\Platform\Services\OnboardingService::accessibleVendorUrl('store.appearance');
    $categoriesUrl = \App\Modules\Platform\Services\OnboardingService::accessibleVendorUrl('catalog.categories.index');
    $checklistUrl = vendor_route('onboarding', ['tab' => 'checklist']);
    $ready = fn (bool $done): string => __('platform::dashboard_home.hero.states.'.($done ? 'ready' : 'todo'));
    $chips = [
        'top' => ['label' => __('platform::dashboard_home.hero.chips.domain'), 'url' => $health->domainUrl, 'state' => $ready($health->domainReady), 'ready' => $health->domainReady],
        'end' => ['label' => __('platform::dashboard_home.hero.chips.payment'), 'url' => $health->paymentUrl, 'state' => $ready($health->paymentReady), 'ready' => $health->paymentReady],
        'start' => [
            'label' => __('platform::dashboard_home.hero.chips.inventory'),
            'url' => $health->inventoryUrl,
            'state' => $health->inventoryHealthy() ? __('platform::dashboard_home.hero.states.healthy') : __('platform::dashboard_home.hero.states.low', ['count' => \Illuminate\Support\Number::format($health->lowStock, locale: \App\Shared\Support\Locale::numberLocale())]),
            'ready' => $health->inventoryHealthy(),
        ],
        'bottom' => ['label' => __('platform::dashboard_home.hero.chips.profit'), 'url' => null, 'state' => $health->profit ?? '—', 'ready' => true, 'ltr' => true],
    ];
    $radius = 62;
    $circumference = round(2 * M_PI * $radius, 2);
    $power = $health->storePower;
@endphp
<x-vendor::layout :title="__('platform::panel.dashboard')" :heading="__('platform::dashboard_vendor.welcome', ['store' => $tenant->name])" page="vendor-dashboard">
    <header class="flex flex-wrap items-center justify-between gap-4 max-lg:hidden" data-reveal="fade-up">
        <div class="grid min-w-0 gap-1">
            <h1 class="text-[26px] font-bold leading-[1.5] text-ink sm:text-[32px]">{{ __('platform::dashboard_vendor.welcome', ['store' => $tenant->name]) }}</h1>
            <p class="text-sm text-ink-muted">{{ __('platform::dashboard_vendor.subtitle') }}</p>
        </div>
        <div class="flex w-full flex-wrap gap-3 sm:w-auto sm:gap-6">
            @if ($customizeUrl)
                <a href="{{ $customizeUrl }}" class="vnd-cta vnd-cta-primary flex-1 sm:w-[211px] sm:flex-none"><x-ui::icon name="edit" :size="24" />{{ __('platform::dashboard_vendor.customize') }}</a>
            @endif
            <a href="{{ $storeUrl }}" target="_blank" rel="noopener" class="vnd-cta vnd-cta-outline flex-1 sm:w-[211px] sm:flex-none"><x-ui::icon name="eye" :size="24" />{{ __('platform::vendor.view_store') }}</a>
        </div>
    </header>

    @if ($progress->launched && ! $health->paymentReady)
        {{-- Decision #212: a launched store without a gateway on its own keys. --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-control border border-warning bg-warning-bg px-4 py-3 text-sm text-ink" role="alert" data-payments-alert>
            <span class="flex items-start gap-2">
                <x-ui::icon name="alert-triangle" :size="18" class="mt-0.5 shrink-0 text-warning" />
                <span><span class="font-semibold">{{ __('platform::dashboard_vendor.payments_alert.title') }}</span> {{ __('platform::dashboard_vendor.payments_alert.body') }}</span>
            </span>
            @if ($health->paymentUrl)
                <x-ui::button size="sm" icon="credit-card" :href="$health->paymentUrl">{{ __('platform::onboarding.steps.payment_readiness.action') }}</x-ui::button>
            @endif
        </div>
    @endif

    <section class="vnd-hero relative isolate overflow-hidden rounded-[24px] p-4 text-[#f5f5f5]" aria-labelledby="hero-title" data-reveal="fade-up" data-dashboard-widget="health">
        <div class="relative flex min-h-[372px] flex-col-reverse items-center justify-end gap-6 px-0 py-6 sm:px-6 lg:flex-row lg:gap-10 lg:py-0 xl:px-10">
            <div class="flex w-full max-w-[426px] flex-col justify-center gap-[15px]">
                <h2 id="hero-title" class="text-lg font-bold leading-[1.5] sm:text-xl">{{ __('platform::dashboard_home.hero.title') }}</h2>
                <p class="text-sm leading-[1.5] text-[#a3a3a3]">{{ __('platform::dashboard_home.hero.body') }}</p>
                <ul class="flex flex-wrap gap-x-[19px] gap-y-3 text-xs">
                    <li class="flex items-center gap-1"><x-ui::icon name="check-circle" :size="16" class="text-success" /><span data-active-products>{{ trans_choice('platform::dashboard_home.hero.active_products', $health->activeProducts, ['count' => \Illuminate\Support\Number::format($health->activeProducts, locale: \App\Shared\Support\Locale::numberLocale())]) }}</span></li>
                    <li class="flex items-center gap-1"><x-ui::icon name="check-circle" :size="16" class="text-success" />{{ __('platform::dashboard_home.hero.auto_inventory') }}</li>
                    <li class="flex items-center gap-1"><x-ui::icon name="check-circle" :size="16" class="text-success" />{{ __('platform::dashboard_home.hero.direct_prices') }}</li>
                </ul>
                @if ($health->productsUrl || $categoriesUrl)
                    <div class="mt-2 flex gap-4 sm:gap-6">
                        @if ($health->productsUrl)
                            <a href="{{ $health->productsUrl }}" class="vnd-cta vnd-cta-outline min-w-0 flex-1 rounded-[12px] px-3"><x-ui::icon name="eye" :size="24" />{{ __('platform::dashboard_home.hero.view_products') }}</a>
                        @endif
                        @if ($categoriesUrl)
                            <a href="{{ $categoriesUrl }}" class="vnd-cta vnd-cta-primary min-w-0 flex-1 rounded-[12px] px-3">{{ __('platform::dashboard_home.hero.all_categories') }}<x-ui::icon name="arrow-right" :size="22" data-flip /></a>
                        @endif
                    </div>
                @endif
                @unless ($progress->isComplete())
                    <a href="{{ $checklistUrl }}" class="vnd-complete-cta self-start" data-complete-store>{{ __('platform::dashboard_home.hero.complete_now') }}<x-ui::icon name="arrow-right" :size="22" data-flip /></a>
                @endunless
            </div>

            <div class="vnd-power relative my-8 grid size-[232px] shrink-0 place-items-center rounded-full border-2 border-primary lg:my-0" data-power="{{ $power }}">
                <svg class="vnd-power-ring absolute inset-[42px] size-[148px] -rotate-90" viewBox="0 0 148 148" aria-hidden="true">
                    <circle cx="74" cy="74" r="{{ $radius }}" fill="none" stroke="currentColor" stroke-opacity=".18" stroke-width="3" />
                    <circle class="vnd-power-arc" cx="74" cy="74" r="{{ $radius }}" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="{{ $circumference }}" stroke-dashoffset="{{ round($circumference * (1 - $power / 100), 2) }}" />
                </svg>
                @foreach (['top', 'end', 'bottom', 'start'] as $dot)
                    <span class="vnd-power-dot vnd-power-dot-{{ $dot }}" aria-hidden="true"></span>
                @endforeach
                <p class="relative text-center leading-[1.5]">
                    <span class="block text-[44px] font-bold text-white" dir="ltr">{{ $power }}%</span>
                    <span class="block text-[13px] text-white">{{ __('platform::dashboard_vendor.hero.power') }}</span>
                </p>
                @foreach ($chips as $position => $chip)
                    @php($tag = $chip['url'] ? 'a' : 'span')
                    <{{ $tag }} @if ($chip['url']) href="{{ $chip['url'] }}" @endif class="vnd-power-chip vnd-power-chip-{{ $position }}" data-health-chip="{{ $position }}">
                        <span class="block text-center text-[8px] text-white">{{ $chip['label'] }}</span>
                        <span @class(['flex items-center gap-1 whitespace-nowrap text-xs', 'text-success' => $chip['ready'], 'text-primary' => ! $chip['ready']])><span class="size-[7px] shrink-0 rounded-full bg-current" aria-hidden="true"></span><span @if ($chip['ltr'] ?? false) dir="ltr" @endif>{{ $chip['state'] }}</span></span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </div>
    </section>

    @if ($showChecklist)
        <x-vendor::setup-progress :progress="$progress" hideable />
    @endif

    @if ($performance !== null)
        @include('platform::vendor.dashboard._performance')
    @endif

    @include('platform::vendor.dashboard._pay-alert', ['owed' => $widgets->owed, 'failed' => $widgets->failed('owed')])
    @include('platform::vendor.dashboard._opportunities')
    @include('platform::vendor.dashboard._new-in')
    @include('ai::vendor.ad-studio.dashboard-widget')
    @include('platform::vendor.dashboard._brand')
    @include('platform::vendor.dashboard._storefront')
    @include('platform::vendor.dashboard._order-product')

    @include('affiliates::vendor._partner')

    @if ($widgets->opportunities !== null)
        @include('commerce::vendor.flash-sales._attach-modal')
    @endif
</x-vendor::layout>
