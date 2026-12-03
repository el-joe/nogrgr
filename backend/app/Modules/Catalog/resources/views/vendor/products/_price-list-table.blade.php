{{--
    One price list table (decision #206): the product or one variant. Desktop = a table with a
    sticky header; under 768 px every row is a stacked card of label / value pairs
    (vendor/price-sheet.css). Cells marked data-cell are refreshed from the server preview.
    Data: $section (PriceListSection), $canManage, $multiVariant (shows "Apply to all variants").
--}}
@php
    $labels = [
        'country' => __('catalog::vendor.price_list.country'),
        'cost' => __('catalog::vendor.price_list.cost_price'),
        'profit' => __('catalog::vendor.price_list.profit'),
        'sale' => __('catalog::vendor.price_list.sale_price'),
        'shipping' => __('catalog::vendor.price_list.fixed_shipping'),
        'customer' => __('catalog::vendor.price_list.customer_price'),
    ];
@endphp
<table class="vnd-price-table w-full text-sm" data-price-section="{{ $section->key }}">
    <caption class="sr-only">{{ $section->isVariant ? __('catalog::vendor.price_list.variant_prices').' — '.$section->label : __('catalog::vendor.price_list.product_prices') }}</caption>
    <thead>
        <tr>
            <th scope="col" class="text-start">{{ $labels['country'] }}</th>
            <th scope="col" class="text-end">{{ $labels['cost'] }}</th>
            <th scope="col" class="text-start">{{ $labels['profit'] }}</th>
            <th scope="col" class="text-end">{{ $labels['sale'] }}</th>
            <th scope="col" class="text-end">{{ $labels['shipping'] }}</th>
            <th scope="col" class="text-end">{{ $labels['customer'] }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($section->rows as $row)
            @php
                $id = 'pl-'.$section->key.'-'.$row->key;
                $prefix = 'pricing['.$section->key.']['.$row->key.']';
            @endphp
            <tr data-price-row data-section="{{ $section->key }}" data-key="{{ $row->key }}" @if ($row->isDefault()) data-default @endif>
                <th scope="row" class="text-start" data-label="{{ $labels['country'] }}">
                    <span class="inline-flex flex-wrap items-center gap-2">
                        @if ($row->iso2)
                            <span class="vnd-price-iso" dir="ltr" aria-hidden="true">{{ $row->iso2 }}</span>
                        @endif
                        <span class="vnd-price-country">{{ $row->countryName }}</span>
                        @if ($row->isDefault())
                            <span class="vnd-status-pill" data-tone="brand">{{ __('catalog::vendor.price_list.fallback') }}</span>
                        @endif
                    </span>
                </th>
                <td class="text-end" data-label="{{ $labels['cost'] }}" data-cell="cost">{{ $row->unit->cost->format() }}</td>
                <td data-label="{{ $labels['profit'] }}">
                    <div class="vnd-price-profit flex items-start gap-1.5">
                        <label class="sr-only" for="{{ $id }}-type">{{ __('catalog::vendor.price_list.profit_type') }} — {{ $row->countryName }}</label>
                        <select id="{{ $id }}-type" name="{{ $prefix }}[profit_type]" class="ui-control h-9 w-[76px] shrink-0 px-2 text-[13px]" @disabled(! $canManage) data-profit-type>
                            <option value="percentage" @selected($row->rule->type->value === 'percentage')>%</option>
                            <option value="fixed" @selected($row->rule->type->value === 'fixed')>USD</option>
                        </select>
                        <div class="min-w-0 flex-1">
                            <label class="sr-only" for="{{ $id }}-value">{{ __('catalog::vendor.price_list.profit_value') }} — {{ $row->countryName }}</label>
                            <input id="{{ $id }}-value" type="number" step="0.01" min="0" name="{{ $prefix }}[profit_value]" value="{{ rtrim(rtrim(number_format($row->rule->value, 2, '.', ''), '0'), '.') }}" class="ui-control h-9 w-full min-w-[72px] px-2 text-end text-[13px]" dir="ltr" inputmode="decimal" @disabled(! $canManage) data-profit-value>
                        </div>
                        @if ($canManage && $multiVariant)
                            <x-ui::icon-button icon="copy" size="sm" class="shrink-0" :label="__('catalog::vendor.price_list.apply_all_variants_label', ['country' => $row->countryName])" data-apply-all-variants />
                        @endif
                    </div>
                </td>
                <td class="text-end" data-label="{{ $labels['sale'] }}" data-cell="sale">{{ $row->unit->price->format() }}</td>
                <td class="text-end" data-label="{{ $labels['shipping'] }}" data-cell="shipping">{{ $row->unit->fixedShipping->format() }}</td>
                <td class="vnd-price-customer text-end" data-label="{{ $labels['customer'] }}">
                    <span class="inline-flex items-center justify-end gap-2">
                        <span class="vnd-price-spinner" aria-hidden="true"></span>
                        <span data-cell="customer">{{ $row->unit->displayPrice()->format() }}</span>
                    </span>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
