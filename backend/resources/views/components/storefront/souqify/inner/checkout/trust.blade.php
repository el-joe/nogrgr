{{--
    Souqify checkout trust cards. Desktop (1:75513): two mini cards (shipping, returns) and
    the payment logos; phones (m 1:76659): payment methods, privacy (opens the "Why choose"
    popup), delivery, returns — the Elora checkout's content. The shipping card states the
    real quote and follows it (souqify/pages/checkout.js); it is never removed.
--}}
@props(['shipping' => ['state' => 'ok']])
@php
    $badges = app(\App\Modules\Storefront\Services\Catalog\StorefrontShell::class)->paymentBadges();
    $returns = Route::has('storefront.pages.show') ? route('storefront.pages.show', ['slug' => \App\Modules\Storefront\Enums\SystemStorePage::Returns->value]) : null;
    $option = ($shipping['state'] ?? 'ok') === 'ok' ? ($shipping['option'] ?? null) : null;
    $free = [
        'title' => __st('souqify_pages.product.free_delivery'),
        'text' => __st('cart.free_shipping_reached'),
    ];
    $paid = __st('souqify_pages.checkout.delivery');
    $none = __st('souqify_pages.checkout.delivery_unavailable');
    $logo = fn (string $badge): ?string => file_exists(resource_path('images/payments/'.$badge.'.avif')) ? \Illuminate\Support\Facades\Vite::asset('resources/images/payments/'.$badge.'.avif') : null;
@endphp
<div class="sqc-trust" data-reveal-stagger>
    <div class="sqc-mini" data-reveal="fade-up">
        <div data-sqc-free data-free-title="{{ $free['title'] }}" data-free-text="{{ $free['text'] }}" data-paid-title="{{ $paid }}" data-none-text="{{ $none }}">
            <x-ui::icon name="sq-co-truck" :size="22" />
            <strong data-sqc-free-title>{{ ($option['free'] ?? false) ? $free['title'] : $paid }}</strong>
            <span data-sqc-free-text>{{ $option === null ? $none : ($option['free'] ? $free['text'] : $option['price']) }}</span>
        </div>
        <div>
            <x-ui::icon name="sq-co-shield" :size="20" />
            <strong>{{ __st('souqify_pages.product.easy_returns') }}</strong>
            <span>{{ __st('cart.trust.guarantee.damaged') }}</span>
        </div>
    </div>
    @if ($badges)
        <ul class="sqc-badges" role="list" aria-label="{{ __st('elora_pages.product.payment_methods') }}">
            @foreach ($badges as $badge)
                <li>@if ($logo($badge))<img src="{{ $logo($badge) }}" alt="{{ __st('shell.payments.'.$badge) }}" height="27" loading="lazy" decoding="async">@else<span>{{ __st('shell.payments.'.$badge) }}</span>@endif</li>
            @endforeach
        </ul>
    @endif
    <div class="sqc-cards">
        @if ($badges)
            <section data-reveal="fade-up">
                <h3 class="sqc-cards-plain">{{ __st('elora_pages.product.payment_methods') }}</h3>
                <ul class="sqc-cards-logos" role="list">
                    @foreach ($badges as $badge)
                        <li>@if ($logo($badge))<img src="{{ $logo($badge) }}" alt="{{ __st('shell.payments.'.$badge) }}" height="21" loading="lazy" decoding="async">@else<span>{{ __st('shell.payments.'.$badge) }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif
        <button type="button" data-sheet-open="sq-privacy" data-reveal="fade-up">
            <h3><x-ui::icon name="elo-secured" :size="18" />{{ __st('elora_pages.product.privacy_secure') }}</h3>
            <ul role="list">
                <li><x-ui::icon name="elo-check-sm" :size="10" />{{ __st('elora_pages.product.secure_payment') }}</li>
                <li><x-ui::icon name="elo-check-sm" :size="10" />{{ __st('elora_pages.product.privacy_protection') }}</li>
            </ul>
        </button>
        <section data-reveal="fade-up">
            <h3><x-ui::icon name="elo-delivery-truck" :size="18" />{{ __st('cart.trust.delivery') }}</h3>
            <ul role="list">
                <li><x-ui::icon name="elo-check-sm" :size="10" />{{ __st('cart.trust.guarantee.credit') }}</li>
                <li><x-ui::icon name="elo-check-sm" :size="10" />{{ __st('cart.trust.guarantee.no_delivery') }}</li>
            </ul>
        </section>
        <section data-reveal="fade-up">
            <h3><x-ui::icon name="elo-delivery-return" :size="18" />{{ __st('elora_pages.product.returns') }}</h3>
            <ul role="list">
                <li><x-ui::icon name="elo-check-sm" :size="10" />{{ __st('cart.trust.guarantee.damaged') }}</li>
                @if ($returns)
                    <li><a href="{{ $returns }}">{{ __st('elora_pages.product.returns_policy') }}</a></li>
                @endif
            </ul>
        </section>
    </div>
</div>
