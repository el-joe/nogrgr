{{--
    Souqify order details ⇄ tracking, one view for all six variants. Details (Figma 1:75862 /
    m 1:80745): back + "Order #…" + status, Items Ordered, Shipping Information, Payment
    Summary and the action pills; what the Elora details page also has and the frames do not
    draw (cancellation, shipped notice, billing address, refunds, returns per line, timeline,
    activity, pay, return, cancel, help) keeps the same card language.
    Tracking ($panel = tracking): ./tracking. Inputs: $detail, $panel, $seo.
--}}
@php
    use App\Modules\Storefront\Services\Account\AccountOrderPages;
    $money = fn ($amount) => AccountOrderPages::money($amount);
    $d = $detail;
    $address = is_array($d['shipping_address'] ?? null) ? $d['shipping_address'] : [];
    $country = $address['country_name'][app()->getLocale()] ?? $address['country_name']['en'] ?? ($address['country_iso2'] ?? null);
    $line = collect([$address['address_line1'] ?? null, $address['address_line2'] ?? null, $address['city'] ?? null, $address['state'] ?? null, $country])->filter()->implode(', ');
    $json = static fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $help = Route::has('storefront.support.index') ? route('storefront.support.index') : null;
@endphp
@if (($panel ?? 'details') === 'tracking')
    @include('storefront::themes.souqify.pages.orders.tracking')
@else
    @php
        $t = $d['totals'];
        $reviewItems = collect($d['items'])->where('reviewable', true)->map(fn ($item) => ['id' => $item['id'], 'name' => $item['name'], 'image' => $item['image_url'], 'variant' => $item['variant']])->values();
        $meta = implode(' · ', array_filter([
            $d['placed']?->translatedFormat('M j, Y'),
            $d['delivered_at'] ? __st('orders.delivered_on', ['date' => $d['delivered_at']->translatedFormat('M j, Y')]) : null,
        ]));
        $cancelled = $d['cancellation'] ?? null;
        $eta = $d['shipping']['delivery_min_date']
            ? \Illuminate\Support\Carbon::parse($d['shipping']['delivery_min_date'])->translatedFormat('D j M').($d['shipping']['delivery_max_date'] && $d['shipping']['delivery_max_date'] !== $d['shipping']['delivery_min_date'] ? ' – '.\Illuminate\Support\Carbon::parse($d['shipping']['delivery_max_date'])->translatedFormat('D j M') : '')
            : null;
        $pay = $d['status'] === 'pending_payment' && Route::has('storefront.checkout.pay') ? route('storefront.checkout.pay', ['order' => $d['uuid']]) : null;
        $invoice = route('storefront.orders.invoice', $d['uuid']);
        $number = __st('elora_pages.account.order_title', ['number' => $d['number']]);
    @endphp
    <x-sf::souqify.inner.account.layout :title="$number" page="order" :seo="$seo" order-tab="all" appbar>
        <x-sf::souqify.inner.account.appbar :title="'#'.$d['number']" :sub="$meta" :back="route('storefront.orders.index')">
            <a href="{{ $invoice }}" target="_blank" rel="noopener" class="sqa-round sqa-round-accent mo-press" aria-label="{{ __st('orders.download_invoice') }}"><span class="sqa-ico sqa-ico-download" aria-hidden="true"></span></a>
        </x-sf::souqify.inner.account.appbar>

        <header class="sqa-detail-head" data-order-header>
            <a href="{{ route('storefront.orders.index') }}" class="sqa-back mo-press" aria-label="{{ __st('shell.back') }}"><span class="sqa-ico sqa-ico-back rtl:-scale-x-100" aria-hidden="true"></span></a>
            <div class="min-w-0 flex-1">
                <h1 dir="auto">{{ $number }}</h1>
                <p>{{ $meta }}</p>
            </div>
            <x-sf::souqify.inner.account.status :tone="$d['tone']">{{ $d['status_label'] }}</x-sf::souqify.inner.account.status>
        </header>

        <div class="sqa-detail">
            <div class="sqa-col sqa-col-main">
                @if ($cancelled)
                    <section class="sqa-card sqa-card-danger sqa-o-top" role="status" data-order-cancellation>
                        <h2 class="sqa-card-title">{{ __st('orders.cancelled_title') }}</h2>
                        @if ($cancelled['refund'])<p class="text-sm text-[#242424]">{{ __st('orders.cancelled_refund_'.$cancelled['refund']) }}</p>@endif
                        <dl class="sqa-rows">
                            @if ($cancelled['reason'])<div><dt>{{ __st('orders.cancel_reason') }}</dt><dd>{{ $cancelled['reason'] }}</dd></div>@endif
                            @if ($cancelled['at'])<div><dt>{{ __st('orders.cancelled_on') }}</dt><dd>{{ $cancelled['at']->translatedFormat('M j, Y H:i') }}</dd></div>@endif
                            <div><dt>{{ __st('orders.cancelled_by') }}</dt><dd>{{ __st('orders.cancelled_by_'.$cancelled['by']) }}</dd></div>
                        </dl>
                    </section>
                @endif

                @if ($d['status'] === 'shipped')
                    <p class="sqa-notice sqa-o-top" role="status" data-order-shipped-notice>{{ __st('orders.shipped_notice') }}</p>
                @endif

                <section class="sqa-card sqa-items sqa-o-items" aria-labelledby="order-items" data-order-items data-reveal="fade-up">
                    <div class="sqa-items-head">
                        <h2 id="order-items">{{ __st('elora_pages.account.items_ordered') }}</h2>
                        <x-sf::souqify.inner.account.status :tone="$d['tone']" data-order-status class="lg:hidden">{{ $d['status_label'] }}</x-sf::souqify.inner.account.status>
                    </div>
                    <ul class="sqa-lines">
                        @foreach ($d['items'] as $item)
                            @php($state = $d['item_returns'][$item['id']] ?? null)
                            <li class="sqa-line">
                                <x-sf::souqify.inner.account.thumbs :images="[$item['image_url']]" />
                                <div class="sqa-line-text">
                                    <p class="sqa-line-name" dir="auto">{{ $item['name'] }}</p>
                                    <p class="sqa-line-meta">{{ collect([$item['variant'], $item['quantity'] > 1 ? __st('orders.qty_price', ['count' => $item['quantity'], 'price' => $money($item['unit_price'])]) : null])->filter()->implode(' · ') ?: $d['payment_label'] }}@if ($item['reviewed']) · <span class="text-[#008236]">{{ __st('orders.reviewed') }}</span>@endif</p>
                                    <p class="sqa-line-price">{{ $money($item['total']) }}</p>
                                    @if ((int) $item['discount']['amount'] > 0)<p class="sqa-line-meta">{{ __st('orders.discount') }}: − {{ $money($item['discount']) }}</p>@endif
                                    @if ($state && ($state['request'] || ($d['can_return'] && $state['returnable'])))
                                        <p class="flex flex-wrap items-center gap-2 pt-1">
                                            @if ($state['request'])
                                                <a href="{{ route('storefront.returns.show', $state['request']['id']) }}" class="hover:opacity-80" data-item-return><x-sf::order.badge :tone="$state['request']['tone']">{{ $state['request']['label'] }}</x-sf::order.badge></a>
                                            @endif
                                            @if ($d['can_return'] && $state['returnable'])
                                                <a href="{{ route('storefront.returns.create', ['order' => $d['uuid'], 'item' => $item['id']]) }}" class="text-xs font-medium text-sf-accent hover:underline" data-item-return-request>{{ __st('orders.request_item_return') }}@if ($state['available'] < $item['quantity']) ({{ __st('returns.left', ['count' => $state['available']]) }})@endif</a>
                                            @endif
                                        </p>
                                    @endif
                                </div>
                                @if ($item['quantity'] === 1)<p class="sqa-line-qty">{{ __st('orders.qty', ['count' => 1]) }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="sqa-card sqa-o-shipping" aria-labelledby="order-shipping" data-reveal="fade-up">
                    <h2 id="order-shipping" class="sqa-card-title"><span class="sqa-ico sqa-ico-pin" aria-hidden="true"></span>{{ __st('elora_pages.account.shipping_info') }}</h2>
                    <div class="sqa-address">
                        @if (! empty($address['full_name']) || ! empty($address['phone']))
                            <p class="sqa-address-who"><strong dir="auto">{{ $address['full_name'] ?? '' }}</strong>@if (! empty($address['phone']))<span dir="ltr">{{ $address['phone'] }}</span>@endif</p>
                        @endif
                        <p dir="ltr" class="rtl:text-right">{{ auth('customer')->user()?->email }}</p>
                        <p dir="auto">{{ $line ?: '—' }}</p>
                    </div>
                    <dl class="sqa-rows sqa-rows-top">
                        <div><dt>{{ __st('orders.carrier') }}</dt><dd>{{ $d['carrier']['name'] ?: ($d['shipping']['company'] ?: __st('orders.not_available')) }}</dd></div>
                        <div><dt>{{ __st('elora_pages.tracking.number') }}</dt><dd dir="ltr">
                            @if ($d['carrier']['tracking'] && $d['carrier']['url'])
                                <a href="{{ $d['carrier']['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sf-accent hover:underline">{{ $d['carrier']['tracking'] }}</a>
                            @else
                                {{ $d['carrier']['tracking'] ?: __st('orders.not_available') }}
                            @endif
                        </dd></div>
                        <div><dt>{{ __st('orders.estimated') }}</dt><dd>{{ $eta ?? __st('orders.not_available') }}</dd></div>
                    </dl>
                    <div class="sqa-billing">
                        <h3>{{ __st('orders.billing_address') }}</h3>
                        @if ($d['same_billing'])
                            <p>{{ __st('orders.same_as_shipping') }}</p>
                        @else
                            <x-sf::order.address :address="$d['billing_address']" />
                        @endif
                    </div>
                </section>

                @if ($d['refunds'] !== [])
                    <section class="sqa-card sqa-o-rest" aria-labelledby="order-refunds" data-order-refunds data-reveal="fade-up">
                        <h2 id="order-refunds" class="sqa-card-title">{{ __st('orders.refunds') }}</h2>
                        <x-sf::order.refunds :refunds="$d['refunds']" />
                    </section>
                @endif

                <section class="sqa-card sqa-o-rest scroll-mt-28" id="tracking" aria-labelledby="order-tracking" data-order-tracking data-reveal="fade-up">
                    <h2 id="order-tracking" class="sqa-card-title">{{ __st('orders.tracking') }}</h2>
                    <x-sf::order.timeline :steps="$d['tracking']" />
                    @if (collect($d['tracking'])->reject(fn (array $step) => $step['upcoming'] ?? false)->count() === 1 && ! $cancelled)
                        <p class="text-xs text-sf-muted">{{ __st('orders.tracking_empty') }}</p>
                    @endif
                </section>

                @if ($d['activity'] !== [])
                    <section class="sqa-card sqa-o-rest" aria-labelledby="order-activity" data-order-activity data-reveal="fade-up">
                        <h2 id="order-activity" class="sqa-card-title">{{ __st('orders.activity') }}</h2>
                        <dl class="sqa-rows">
                            @foreach ($d['activity'] as $entry)
                                <div><dt>{{ $entry['at']?->translatedFormat('M j, Y H:i') }}</dt><dd>{{ $entry['label'] }}</dd></div>
                            @endforeach
                        </dl>
                    </section>
                @endif
            </div>

            <aside class="sqa-col sqa-col-side">
                <section class="sqa-card sqa-o-payment" aria-labelledby="order-payment" data-order-payment data-reveal="fade-up">
                    <h2 id="order-payment" class="sqa-card-title"><span class="sqa-ico sqa-ico-payment" aria-hidden="true"></span>{{ __st('elora_pages.account.payment_summary') }}</h2>
                    <dl class="sqa-rows">
                        <div><dt>{{ __st($d['has_fixed_shipping'] ? 'orders.items_subtotal' : 'orders.items_subtotal_plain') }}</dt><dd>{{ $money($t['subtotal']) }}</dd></div>
                        <div><dt>{{ __st('orders.shipping') }}@if ($d['shipping']['company']) · {{ $d['shipping']['company'] }}@endif</dt><dd>{{ (int) $t['shipping']['amount'] === 0 ? __st('orders.free') : $money($t['shipping']) }}</dd></div>
                        @if ((int) $t['flash_discount']['amount'] > 0)<div><dt>{{ __st('orders.discount') }}</dt><dd>− {{ $money($t['flash_discount']) }}</dd></div>@endif
                        @if ((int) $t['coupon_discount']['amount'] > 0)<div><dt>{{ __st('orders.coupon', ['code' => $d['coupon_code']]) }}</dt><dd>− {{ $money($t['coupon_discount']) }}</dd></div>@endif
                        @if ((int) $t['tax']['amount'] > 0)<div><dt>{{ __st('orders.tax') }}</dt><dd>{{ $money($t['tax']) }}</dd></div>@endif
                        <div class="sqa-sum-total"><dt>{{ __st('orders.total') }}</dt><dd>{{ $money($t['grand_total']) }}</dd></div>
                    </dl>
                    <dl class="sqa-rows sqa-rows-top">
                        <div><dt>{{ __st('elora_pages.account.payment_method') }}</dt><dd>{{ $d['payment_label'] ?: __st('orders.not_available') }}</dd></div>
                        <div><dt>{{ __st('orders.payment_status') }}</dt><dd @class(['!text-[#00a63e]' => $d['payment_status'] === 'paid'])>{{ $d['payment_status_label'] }}</dd></div>
                    </dl>
                </section>

                <section class="sqa-actions sqa-o-actions" data-order-actions data-reveal="fade-up">
                    @if ($pay)
                        <a href="{{ $pay }}" class="sqa-pill sqa-pill-primary mo-press"><span class="sqa-ico sqa-ico-payment" aria-hidden="true"></span>{{ __st('orders.complete_payment') }}</a>
                    @endif
                    @unless ($cancelled)
                        <a href="{{ route('storefront.orders.tracking', $d['uuid']) }}" class="sqa-pill sqa-pill-ink mo-press"><span class="sqa-ico sqa-ico-truck" aria-hidden="true"></span>{{ __st('elora_pages.account.track') }}</a>
                    @endunless
                    <button type="button" class="sqa-pill sqa-pill-half mo-press" data-reorder="{{ $json(collect($d['items'])->map(fn ($item) => ['store_product_id' => $item['store_product_id'], 'variant_id' => $item['variant_id'], 'quantity' => $item['quantity'], 'name' => $item['name']])->values()) }}"><span class="sqa-ico sqa-ico-reorder" aria-hidden="true"></span>{{ __st('orders.reorder') }}</button>
                    @if ($reviewItems->isNotEmpty())
                        <button type="button" class="sqa-pill sqa-pill-half sqa-pill-review mo-press" data-sheet-open="sf-write-review" data-review="{{ $json(['url' => route('store-api.v1.orders.items.review', ['order' => $d['uuid'], 'item' => '__ITEM__']), 'items' => $reviewItems]) }}"><span class="sqa-ico sqa-ico-star" aria-hidden="true"></span>{{ __st('orders.write_review') }}</button>
                    @endif
                    <a href="{{ $invoice }}" target="_blank" rel="noopener" class="sqa-pill sqa-pill-primary sqa-pill-invoice mo-press"><span class="sqa-ico sqa-ico-download" aria-hidden="true"></span>{{ __st('orders.download_invoice') }}</a>
                    @if ($d['can_return'] && $d['returns_left'] > 0)
                        <a href="{{ route('storefront.returns.create', $d['uuid']) }}" class="sqa-pill mo-press">{{ __st('orders.request_return', ['count' => $d['returns_left']]) }}</a>
                    @endif
                    @if ($d['cancellable'])
                        <button type="button" class="sqa-pill sqa-pill-danger mo-press" data-sheet-open="sf-cancel-order" data-cancel-order="{{ $json(['url' => route('store-api.v1.orders.cancel', $d['uuid']), 'number' => $d['number'], 'paid' => $d['payment_status'] === 'paid' ? $money($t['grand_total']) : null]) }}"><span class="sqa-ico sqa-ico-trash" aria-hidden="true"></span>{{ __st('orders.cancel_before_shipping') }}</button>
                    @endif
                </section>

                @if ($help)
                    <section class="sqa-card sqa-o-rest" data-order-help data-reveal="fade-up">
                        <h2 class="sqa-card-title">{{ __st('orders.help_title') }}</h2>
                        <p class="text-sm text-[#808080]">{{ __st('orders.help_text') }}</p>
                        <a href="{{ $help }}" class="sqa-pill mo-press">{{ __st('orders.contact_support') }}</a>
                    </section>
                @endif
            </aside>
        </div>

        <x-sf::order.cancel-modal />
        <x-sf::order.review-modal />
    </x-sf::souqify.inner.account.layout>
@endif
