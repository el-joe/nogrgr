{{--
    One dashboard opportunity (VEN-009c, Dashboard 12:11267 card) on x-ui::opportunity-card
    with the OpportunityInsightData of the product. Added → "Add to Flash Sale" (VEN-041b
    modal) + "Add to trending" (featured toggle) + purple "Create your Ad" (AI Advertising
    Studio, VEN-010c); not added → "Add to store & create your Ad" (VEN-011 import, then the
    studio opens on the new store product) or "Add to store" without ad access.
    Data: $product (central Product), $storeProductId (int|null), $insight, $widgets.
--}}
@php
    $image = $product->primaryImageUrl('card') ?? $product->media->first()?->url();
    $added = $storeProductId !== null;
    $canAd = $widgets->can('create_ad');
@endphp
<x-ui::opportunity-card
    class="vnd-rail-item"
    data-dashboard-card
    :data-product-id="$product->id"
    :image="$image"
    :name="$product->name"
    :summary="$product->summary"
    :insight="$insight"
    :added="$added"
>
    <x-slot:actions>
        @if ($added && ($widgets->can('flash_sale') || $widgets->can('import')))
            <div class="flex gap-3">
                @if ($widgets->can('flash_sale'))
                    <button type="button" class="ui-opp-option" data-added data-remote-modal="flash-sale-attach-modal" data-url="{{ vendor_route('marketing.flash-sales.available-for-product', ['product' => $storeProductId]) }}"><x-ui::icon name="zap" :size="20" />{{ __('catalog::opportunity_card.add_flash_sale') }}</button>
                @endif
                @if ($widgets->can('import'))
                    <button type="button" class="ui-opp-option" aria-pressed="false" data-trending data-url="{{ vendor_route('catalog.products.featured', ['product' => $storeProductId]) }}" data-done-label="{{ __('catalog::opportunity_card.trending_added') }}"><x-ui::icon name="chart" :size="20" /><span data-label>{{ __('catalog::opportunity_card.add_trending') }}</span></button>
                @endif
            </div>
        @endif
        @if ($added && $canAd)
            <button type="button" class="vnd-card-cta" data-added data-ad-studio-open data-product-id="{{ $storeProductId }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}"><x-ui::icon name="ad-magic" :size="20" />{{ __('catalog::opportunity_card.create_ad') }}</button>
        @elseif (! $added && $widgets->can('import'))
            <button type="button" class="vnd-card-cta" data-dashboard-import data-url="{{ vendor_route('catalog.products.new.import') }}" data-id="{{ $product->id }}" @if ($canAd) data-then-ad data-product-name="{{ $product->name }}" data-product-image="{{ $image }}" @endif><x-ui::icon :name="$canAd ? 'ad-magic' : 'plus'" :size="20" /><span data-label>{{ $canAd ? __('catalog::opportunity_card.add_and_ad') : __('catalog::opportunity_card.add_to_store') }}</span></button>
        @endif
    </x-slot:actions>
</x-ui::opportunity-card>
