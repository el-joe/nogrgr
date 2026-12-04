{{--
    Account › Coupons & offers (Ecommet account menu, 1:1833): store + platform coupons usable now
    (copy code, apply to the cart) and the ones already used. Inputs: $available, $used, $seo.
--}}
<x-sf::account.layout :title="__st('menu.coupons.title')" active="coupons" page="coupons" :seo="$seo">
    <div class="grid grid-cols-1 gap-5" data-coupons data-cart-url="{{ Route::has('storefront.cart') ? route('storefront.cart') : '' }}" data-copied="{{ __st('menu.coupons.copied') }}" data-applying="{{ __st('menu.coupons.applied') }}" data-error="{{ __st('menu.coupons.error') }}">
        @foreach (['available' => $available, 'used' => $used] as $group => $coupons)
            @if ($coupons)
                <section class="grid grid-cols-1 gap-3" aria-labelledby="sf-coupons-{{ $group }}">
                    <h2 id="sf-coupons-{{ $group }}" class="text-base font-semibold text-sf-ink">{{ __st('menu.coupons.'.$group) }}</h2>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2" data-reveal-stagger>
                        @foreach ($coupons as $coupon)
                            <article class="sf-card grid gap-3 p-4 {{ $group === 'used' ? 'opacity-70' : '' }}" data-reveal="fade-up" data-coupon-card>
                                <div class="flex items-start justify-between gap-3">
                                    <div class="grid min-w-0 gap-0.5">
                                        <p class="text-lg font-semibold leading-6 text-sf-ink">{{ $coupon['type'] === 'free_shipping' ? __st('menu.coupons.free_shipping') : __st('menu.coupons.off', ['value' => $coupon['value']]) }}</p>
                                        @if ($coupon['name'])<p class="truncate text-sm text-sf-muted">{{ $coupon['name'] }}</p>@endif
                                    </div>
                                    <x-ui::icon name="percent" :size="24" class="shrink-0 text-sf-accent" />
                                </div>
                                <ul class="grid gap-0.5 text-xs leading-4 text-sf-muted">
                                    @if ($coupon['min_spend'])<li>{{ __st('menu.coupons.min_spend', ['amount' => $coupon['min_spend']]) }}</li>@endif
                                    @if ($coupon['max_discount'])<li>{{ __st('menu.coupons.max_discount', ['amount' => $coupon['max_discount']]) }}</li>@endif
                                    @if ($coupon['first_order_only'])<li>{{ __st('menu.coupons.first_order') }}</li>@endif
                                    <li>{{ $coupon['ends_at'] ? __st('menu.coupons.valid_until', ['date' => $coupon['ends_at']->translatedFormat('M d, Y')]) : __st('menu.coupons.no_expiry') }}</li>
                                </ul>
                                <div class="flex items-center gap-2 rounded-lg border border-dashed border-sf-line px-3 py-2">
                                    <code class="min-w-0 flex-1 truncate text-sm font-semibold tracking-wider text-sf-ink" dir="ltr">{{ $coupon['code'] }}</code>
                                    <button type="button" class="inline-flex shrink-0 items-center gap-1.5 text-xs font-medium text-sf-accent hover:underline" data-coupon-copy="{{ $coupon['code'] }}"><x-ui::icon name="copy" :size="16" /><span data-label>{{ __st('menu.coupons.copy') }}</span></button>
                                </div>
                                @if ($group === 'available')
                                    <button type="button" class="sf-btn sf-btn-cta min-h-9 px-4 text-xs" data-coupon-use="{{ $coupon['code'] }}">{{ __st('menu.coupons.use') }}</button>
                                    <p class="text-xs text-sf-danger" role="alert" data-coupon-error hidden></p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        @unless ($available || $used)
            <x-sf::order.empty icon="percent" :title="__st('menu.coupons.empty_title')" :text="__st('menu.coupons.empty_text')" :action="__st('menu.coupons.empty_action')" :href="Route::has('storefront.home') ? route('storefront.home') : null" data-reveal="fade-up" />
        @endunless
    </div>
</x-sf::account.layout>
