{{--
    Shipping details modal body (VEN-010e, Tenant Panel Layout 12:16200): per destination the
    "FREE SHIPPING · On combined orders of N KG or more" line (lowest free band of the
    country's zone, ShippingQuoteService::freeShippingThreshold) and "Under N KG", the
    destination select (294 × 54 #F0F0F0 r8), then "Shipping Fee" (SemiBold 24 #FD6F04) with
    the fixed shipping, weight, zone and delivery window.
    Data: $product, $rows (Shipping\ProductShippingDetailsService).
--}}
@php
    $quotes = app(\App\Modules\Shipping\Services\ShippingQuoteService::class);
    $kg = static fn (int $grams): string => rtrim(rtrim(number_format($grams / 1000, 2), '0'), '.');
@endphp
<div class="grid gap-4" data-shipping-details>
    @if ($rows === [])
        <x-ui::empty-state compact icon="truck" :description="__('catalog::vendor.products.no_countries')" />
    @else
        @foreach ($rows as $index => $row)
            @php($free = $row['available'] ? $quotes->freeShippingThreshold((int) $row['country_id']) : null)
            <div class="grid gap-4" data-shipping-intro="{{ $row['country_id'] }}" @if ($index > 0) hidden @endif>
                @if ($free !== null)
                    <div>
                        <p class="text-sm font-medium uppercase text-ink-muted">{{ __('catalog::vendor.shipping.free') }}</p>
                        <p class="text-xl font-semibold text-primary">{{ $free === 0 ? __('catalog::vendor.shipping.free_always') : __('catalog::vendor.shipping.free_from', ['kg' => $kg($free)]) }}</p>
                    </div>
                @endif
                <div>
                    @if ($free)
                        <p class="text-sm text-ink-muted">{{ __('catalog::vendor.shipping.under', ['kg' => $kg($free)]) }}</p>
                    @endif
                    <p class="text-xl font-semibold text-primary">{{ __('catalog::vendor.shipping.select_hint') }}</p>
                </div>
            </div>
        @endforeach
        <x-ui::select name="shipping_country" :label="__('catalog::vendor.shipping.destination')" label-hidden :options="collect($rows)->mapWithKeys(fn ($row) => [$row['country_id'] => $row['country'].' ('.$row['iso2'].')'])->all()" :selected="$rows[0]['country_id']" data-shipping-select class="sm:max-w-[294px]" />
        @foreach ($rows as $index => $row)
            <dl class="grid gap-3" data-shipping-country="{{ $row['country_id'] }}" @if ($index > 0) hidden @endif>
                @if ($row['available'])
                    <div>
                        <dt class="text-sm text-ink-muted">{{ __('catalog::vendor.shipping.fee') }}</dt>
                        <dd class="text-2xl font-semibold text-primary" dir="ltr">{{ $row['zone_fee']->format() }}</dd>
                    </div>
                    <div class="grid gap-1 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-ink-secondary">{{ __('catalog::vendor.shipping.fixed') }}</dt><dd class="font-medium text-ink" dir="ltr">{{ $row['fixed_shipping']->format() }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-ink-secondary">{{ __('catalog::vendor.shipping.weight') }}</dt><dd class="font-medium text-ink" dir="ltr">{{ number_format($row['weight_grams']) }} g</dd></div>
                        @if ($row['zone'])
                            <div class="flex justify-between gap-4"><dt class="text-ink-secondary">{{ __('catalog::vendor.shipping.zone') }}</dt><dd class="font-medium text-ink">{{ $row['zone'] }}{{ $row['band'] ? ' · '.$row['band'] : '' }}</dd></div>
                        @endif
                        <div class="flex justify-between gap-4"><dt class="text-ink-secondary">{{ __('catalog::vendor.shipping.delivery') }}</dt><dd class="font-medium text-ink" dir="ltr">{{ \Illuminate\Support\Carbon::parse($row['min_date'])->translatedFormat('j M') }} – {{ \Illuminate\Support\Carbon::parse($row['max_date'])->translatedFormat('j M') }}</dd></div>
                    </div>
                @else
                    <div class="rounded-control bg-warning-bg p-3 text-sm text-warning">{{ $row['message'] ?? __('catalog::vendor.shipping.unavailable') }}</div>
                @endif
            </dl>
        @endforeach
    @endif
</div>
