{{--
    One dashboard opportunity (VEN-009c, Dashboard 12:11267 card, x-ui::product-card): a best-selling offered
    central product. Added → "Add to flash sale" (existing VEN-041b modal, store product
    id) + "Create your Ad" (VEN-010c AI Advertising Studio, VEN-009e); not added → "Add to
    store" (existing VEN-011 import). Data: $product (central
    Product), $storeProductId (int|null), $widgets.
--}}
@php
    $image = $product->media->first()?->url();
    $added = $storeProductId !== null;
@endphp
<x-ui::product-card
    class="vnd-rail-item"
    data-dashboard-card
    :image="$image"
    :name="$product->name"
    :summary="$product->summary"
    :chip-label="$product->sold_count > 0 ? __('platform::dashboard_vendor.opportunities.sold') : null"
    :chip-value="$product->sold_count > 0 ? number_format($product->sold_count) : null"
    :price-label="__('platform::dashboard_vendor.opportunities.cost')"
    :price="$product->costBasis()->format()"
    :price-hint="__('platform::dashboard_vendor.opportunities.cost_hint')"
    :side-label="__('platform::dashboard_vendor.opportunities.stock')"
    :side-value="number_format($product->stock)"
>
    <x-slot:badges>
        <span class="ui-product-chip" data-tone="purple" @if (! $added) hidden @endif data-added-ribbon>{{ __('platform::dashboard_vendor.opportunities.already') }}</span>
    </x-slot:badges>
    <x-slot:actions>
        @if ($added && $widgets->can('flash_sale'))
            <button type="button" class="vnd-card-cta" data-added data-remote-modal="flash-sale-attach-modal" data-url="{{ vendor_route('marketing.flash-sales.available-for-product', ['product' => $storeProductId]) }}"><x-ui::icon name="zap" :size="20" />{{ __('platform::dashboard_vendor.opportunities.add_to_flash_sale') }}</button>
        @elseif (! $added && $widgets->can('import'))
            <button type="button" class="vnd-card-cta" data-dashboard-import data-url="{{ vendor_route('catalog.products.new.import') }}" data-id="{{ $product->id }}"><x-ui::icon name="plus" :size="20" /><span data-label>{{ __('platform::dashboard_vendor.opportunities.add_to_store') }}</span></button>
        @endif
        @if ($added && $widgets->can('create_ad'))
            <button type="button" class="vnd-card-cta ads-card-cta-ai" data-ad-studio-open data-product-id="{{ $storeProductId }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}"><x-ui::icon name="ad-magic" :size="20" />{{ __('ai::ad_studio.widget.create') }}</button>
        @endif
    </x-slot:actions>
</x-ui::product-card>
