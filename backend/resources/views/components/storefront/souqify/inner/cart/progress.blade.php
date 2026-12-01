{{--
    Souqify free-shipping bar (Figma 1:75046 · m 1:76392): "0 g" at the start, the fill ending in
    "( remaining ) Free Shipping!" + truck, the threshold at the end (Market: orange on desktop, yellow on
    phones). Reached → green "unlocked". As the Elora cart box (#136) it is never dropped: without a
    weight threshold it states what shipping really costs there (free / fee / not available).
--}}
@props(['free' => null, 'shipping' => null])
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@if ($free !== null)
    @php
        $grams = fn (int $value) => $value >= 1000 ? __st('cart.weight_kg', ['value' => rtrim(rtrim(number_format($value / 1000, 2), '0'), '.')]) : __st('cart.weight_g', ['value' => $value]);
        $progress = (int) $free['progress'];
    @endphp
    <div {{ $attributes->class(['sqk-ship', 'is-reached' => $free['reached']]) }} data-cart-progress role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}" aria-label="{{ __st('cart.free_shipping_progress') }}">
        <span class="sqk-ship-start"><bdi>{{ $grams(0) }}</bdi></span>
        <span class="sqk-ship-end"><bdi>{{ $grams((int) $free['threshold_grams']) }}</bdi></span>
        <span class="sqk-ship-fill" data-width="{{ $progress }}">
            <span class="sqk-ship-label">
                @if ($free['reached'])
                    <span class="min-w-0 truncate">{{ __st('cart.free_shipping_reached') }}</span>
                @else
                    <span class="sqk-ship-left">( <bdi>{{ $grams((int) $free['remaining_grams']) }}</bdi> )</span>
                    <span class="sqk-ship-word">{{ __st('souqify_pages.cart.free_label') }}</span>
                @endif
                <span class="sqk-ico sqk-ico-truck rtl:-scale-x-100" aria-hidden="true"></span>
            </span>
        </span>
    </div>
@elseif ($shipping !== null)
    @php($shipsFree = $shipping['available'] && $shipping['free'])
    <div {{ $attributes->class(['sqk-ship sqk-ship-flat', 'is-reached' => $shipsFree]) }} data-cart-progress data-no-threshold role="status">
        <span class="sqk-ship-label">
            @if ($shipsFree)
                <span>{{ __st('cart.free_shipping_reached') }}</span>
            @elseif ($shipping['available'])
                <span>{{ __st('souqify_pages.cart.shipping_for_cart', ['amount' => StorefrontCart::price($shipping['amount'])]) }}</span>
            @else
                <span>{{ $shipping['message'] ?: __st('souqify_pages.cart.shipping_later') }}</span>
            @endif
            <span class="sqk-ico sqk-ico-truck rtl:-scale-x-100" aria-hidden="true"></span>
        </span>
    </div>
@endif
