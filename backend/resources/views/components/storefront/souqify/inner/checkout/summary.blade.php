{{--
    Souqify checkout "Order Summary" (Figma 1:75299 right card / m 1:76569): 32px title,
    item rows (square image, name, variant, estimated delivery in green, price + struck price,
    − n + stepper / trash with the shared cart hooks), then Subtotal / Shipping · carrier /
    Discount, promo code, "Total due". Phones: the rows are cards and the totals sit in the
    "Order Summary" card. Same content and numbers as the Elora summary. Re-rendered by
    `storefront.checkout.fragment` when the address, a quantity or the coupon changes —
    hooks: data-checkout-summary, data-checkout-total, data-cart-line, data-coupon*.
--}}
@props(['cart'])
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@php
    $totals = $cart['totals'];
    $shipping = $cart['shipping'];
    $coupon = $cart['coupon'];
    $delivery = $cart['delivery'];
    $carrier = $delivery['company_name'] ?? $shipping['rate'] ?? null;
    $eta = $delivery !== null && $shipping['available']
        ? __st('checkout.estimated_delivery', ['from' => \Illuminate\Support\Carbon::parse($delivery['min_date'])->translatedFormat(\Illuminate\Support\Carbon::parse($delivery['min_date'])->isSameMonth($delivery['max_date']) ? 'j' : 'j F'), 'to' => \Illuminate\Support\Carbon::parse($delivery['max_date'])->translatedFormat('j F')])
        : null;
@endphp
<div class="sqc-sum" data-checkout-summary>
    <h2 class="sqc-sum-title">{{ __st('elora_pages.checkout.order_summary') }}</h2>

    <ul class="sqc-lines" role="list">
        @foreach ($cart['lines'] as $line)
            @php
                $qty = (int) $line['quantity'];
                $removeLabel = __st('cart.remove_item', ['name' => $line['name']]);
                $grams = (float) ($line['weight_grams'] ?? 0);
                $weight = $grams <= 0 ? null : ($grams >= 1000 ? __st('cart.weight_kg', ['value' => rtrim(rtrim(number_format($grams / 1000, 2), '0'), '.')]) : __st('cart.weight_g', ['value' => (int) $grams]));
                $url = route('storefront.product', ['product' => $line['store_product_id']]);
            @endphp
            <li class="sqc-line" data-swipe-remove data-remove-label="{{ $line['name'] }}" data-cart-line="{{ $line['id'] }}" data-quantity="{{ $qty }}">
                <div class="sqc-line-in" data-swipe-content>
                    <a href="{{ $url }}" class="sqc-img" tabindex="-1">
                        @if ($line['image_url'])
                            <img src="{{ $line['image_url'] }}" alt="" width="127" height="127" loading="lazy" decoding="async">
                        @else
                            <x-ui::icon name="image" :size="28" />
                        @endif
                    </a>
                    <div class="sqc-info">
                        <a href="{{ $url }}" class="sqc-name" dir="auto" title="{{ $line['name'] }}">{{ $line['name'] }}</a>
                        @if ($line['variant'])
                            <p class="sqc-variant" dir="auto">{{ $line['variant'] }}</p>
                        @endif
                        @if ($weight)
                            <p class="sqc-weight">{{ $weight }}</p>
                        @endif
                        @if ($line['issue'] !== null)
                            <p class="sqc-issue" role="status">{{ $line['message'] }}</p>
                        @elseif ($eta)
                            <p class="sqc-eta">{{ $eta }}</p>
                        @endif
                        <div class="sqc-line-bottom">
                            <p class="sqc-prices">
                                <span class="sqc-price">{{ StorefrontCart::price($line['total']) }}</span>
                                @if (StorefrontCart::positive($line['discount']))
                                    <del>{{ StorefrontCart::price($line['subtotal']) }}</del>
                                @endif
                            </p>
                            <div class="sqc-stepper" data-sq-stepper>
                                <button type="button" data-swipe-remove-button class="sqc-trash @if ($qty > 1) sqc-trash-multi @endif" aria-label="{{ $removeLabel }}"><x-ui::icon name="elo-trash" :size="20" /></button>
                                <button type="button" data-sq-step="-1" class="sqc-minus" aria-label="{{ __st('elora_pages.cart.decrease') }}" @disabled($qty <= 1)><x-ui::icon name="elo-minus" :size="18" /></button>
                                <label class="sr-only" for="sqc-qty-{{ $line['id'] }}">{{ __st('cart.quantity_for', ['name' => $line['name']]) }}</label>
                                <input id="sqc-qty-{{ $line['id'] }}" type="number" inputmode="numeric" min="1" max="99" value="{{ $qty }}" readonly data-cart-qty>
                                <button type="button" data-sq-step="1" aria-label="{{ __st('elora_pages.cart.increase') }}" @disabled($qty >= 99)><x-ui::icon name="elo-plus" :size="18" /></button>
                            </div>
                        </div>
                    </div>
                </div>
            </li>
        @endforeach
    </ul>

    <div class="sqc-totals">
        <h2 class="sqc-totals-title">{{ __st('elora_pages.checkout.order_summary') }}</h2>
        <dl class="sqc-rows">
            <div class="sqc-row sqc-row-main"><dt>{{ rtrim(__st('elora_pages.cart.subtotal'), ':') }}</dt><dd>{{ StorefrontCart::price($totals['items_total']) }}</dd></div>
            <div class="sqc-row sqc-row-ship">
                <dt>
                    <span>{{ __st('checkout.shipping_label') }}</span>
                    @if ($carrier)<small>{{ $carrier }}</small>@endif
                </dt>
                <dd>
                    @if (! $shipping['available'])
                        <span class="text-sf-danger">—</span>
                    @elseif ($shipping['free'])
                        {{ __st('checkout.free') }}
                    @else
                        {{ StorefrontCart::price($totals['shipping']) }}
                    @endif
                </dd>
            </div>
            @if ($coupon && $coupon['applied'] && StorefrontCart::positive($totals['coupon_discount']))
                <div class="sqc-row sqc-row-ship sqc-row-off"><dt><span>{{ __st('checkout.discount_code', ['code' => $coupon['code']]) }}</span></dt><dd>− {{ StorefrontCart::price($totals['coupon_discount']) }}</dd></div>
            @endif
        </dl>
        <x-sf::souqify.inner.coupon :coupon="$coupon" class="sqc-coupon" />
        <div class="sqc-due">
            <p>{{ __st('souqify_pages.checkout.total_due') }}</p>
            <p data-checkout-total>{{ StorefrontCart::price($totals['grand_total']) }}</p>
        </div>
        <p class="sqc-note">{{ __st('elora_pages.checkout.amount_note') }}</p>
    </div>
</div>
