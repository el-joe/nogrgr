{{-- Product strip of the action modals (design 341:10698 / 342:11128 / 346:12493): thumbnail, name, SKU · door price · variants. Data: $header. --}}
<div class="pa-product">
    <span class="pa-product-thumb">
        @if ($header['image'])
            <img src="{{ $header['image'] }}" alt="" width="56" height="56" loading="lazy" decoding="async">
        @else
            <x-ui::icon name="image" :size="22" />
        @endif
    </span>
    <span class="grid min-w-0 gap-0.5">
        <span class="pa-product-name">{{ $header['name'] }}</span>
        <span class="pa-product-meta">
            @if ($header['sku'])<span dir="ltr">{{ __('ai::actions.sku', ['sku' => $header['sku']]) }}</span>@endif
            @if ($header['price'])<span>· {{ __('ai::actions.door_price') }} <bdi dir="ltr">{{ $header['price'] }}</bdi></span>@endif
            @if ($header['variants'] > 0)<span>· {{ trans_choice('ai::actions.variants', $header['variants'], ['count' => $header['variants']]) }}</span>@endif
        </span>
    </span>
</div>
