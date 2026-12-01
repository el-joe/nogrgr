{{--
    Catalog count chips ($counts {total, active, featured, low_stock, out_of_stock} from
    StoreStockService::counts): each chip is a quick filter of the $target datatable (sets
    the status / stock select of its filters bar; "All" clears both). A swipe row on
    phones. Behaviour: panels/vendor/catalog.js [data-quick-filter].
--}}
@php
    $chips = [
        'total' => ['label' => __('catalog::vendor.counts.total'), 'field' => null, 'value' => null, 'tone' => 'neutral'],
        'active' => ['label' => __('catalog::vendor.counts.active'), 'field' => 'status', 'value' => 'active', 'tone' => 'success'],
        'featured' => ['label' => __('catalog::vendor.counts.featured'), 'field' => 'status', 'value' => 'featured', 'tone' => 'brand'],
        'low_stock' => ['label' => __('catalog::vendor.counts.low_stock'), 'field' => 'stock', 'value' => 'low_stock', 'tone' => 'warning'],
        'out_of_stock' => ['label' => __('catalog::vendor.counts.out_of_stock'), 'field' => 'stock', 'value' => 'out_of_stock', 'tone' => 'danger'],
    ];
@endphp
<div class="vnd-count-chips" role="group" aria-label="{{ __('catalog::vendor.counts.label') }}" data-quick-filters="{{ $target }}" data-reveal="fade-up">
    @foreach ($chips as $key => $chip)
        <button type="button" class="vnd-count-chip" data-tone="{{ $chip['tone'] }}" data-quick-filter @if ($chip['field']) data-field="{{ $chip['field'] }}" data-value="{{ $chip['value'] }}" @endif aria-pressed="false">
            <span>{{ $chip['label'] }}</span>
            <strong dir="ltr">{{ \Illuminate\Support\Number::format((int) ($counts[$key] ?? 0), locale: \App\Shared\Support\Locale::numberLocale()) }}</strong>
        </button>
    @endforeach
</div>
