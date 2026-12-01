{{--
    Opportunity card (Tenant Panel Layout 12:12050 card; square media variant 296:39553) on
    x-ui::opportunity-card: "Already added" / "Cheaper than market by" pills, tag chips
    (category · trend · competition), best markets, the four stat rings, Your cost / Below
    market / Recommended markup, then the Figma actions:
      added     → "Add to Flash Sale" (VEN-041b modal) + "Add to trending" (featured) option
                  tiles + purple "Create your Ad" (AI Advertising Studio; without the studio
                  it opens the markets view instead) — "Markets" link under them;
      not added → orange "Add to store & create your Ad" → select markets modal (VEN-015a).
    data-markets lists the best market country ids (header country filter, opportunities.js).
    Data: $product (central Product), $added (bool), $insight (OpportunityInsightData).
--}}
@php
    $vendor = auth('vendor')->user();
    $image = $product->primaryImageUrl('card') ?? $product->media->first()?->url();
    $storeProductId = $insight->storeProductId;
    $marketsUrl = vendor_route('catalog.opportunities.markets', ['central' => $product->id]);
    $marketIds = collect($insight->markets)->pluck('id')->implode(',');
@endphp
<x-ui::opportunity-card
    data-opportunity-card
    :data-markets="$marketIds"
    :image="$image"
    :name="$product->name"
    :summary="$product->summary"
    :insight="$insight"
    :added="$added"
>
    <x-slot:actions>
        @if ($added && $storeProductId !== null)
            @if ($vendor?->can('flash-sales.manage') || $vendor?->can('catalog.products.manage'))
                <div class="flex gap-3">
                    @if ($vendor?->can('flash-sales.manage'))
                        <button type="button" class="ui-opp-option" data-remote-modal="flash-sale-attach-modal" data-url="{{ vendor_route('marketing.flash-sales.available-for-product', ['product' => $storeProductId]) }}"><x-ui::icon name="zap" :size="20" />{{ __('catalog::opportunity_card.add_flash_sale') }}</button>
                    @endif
                    @if ($vendor?->can('catalog.products.manage'))
                        <button type="button" class="ui-opp-option" aria-pressed="false" data-trending data-url="{{ vendor_route('catalog.products.featured', ['product' => $storeProductId]) }}" data-done-label="{{ __('catalog::opportunity_card.trending_added') }}"><x-ui::icon name="chart" :size="20" /><span data-label>{{ __('catalog::opportunity_card.add_trending') }}</span></button>
                    @endif
                </div>
            @endif
            <button type="button" class="vnd-card-cta" data-added data-ad-studio-open data-studio-only data-product-id="{{ $storeProductId }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}" hidden><x-ui::icon name="ad-magic" :size="20" />{{ __('catalog::opportunity_card.create_ad') }}</button>
            <button type="button" class="vnd-card-cta" data-added data-studio-fallback data-remote-modal="markets-modal" data-url="{{ $marketsUrl }}"><x-ui::icon name="globe" :size="20" />{{ __('catalog::vendor.opportunities.view_markets') }}</button>
        @else
            <button type="button" class="vnd-card-cta" data-remote-modal="markets-modal" data-url="{{ $marketsUrl }}" data-plain-label="{{ __('catalog::opportunity_card.add_to_store') }}"><x-ui::icon name="ad-magic" :size="20" /><span data-label>{{ __('catalog::opportunity_card.add_and_ad') }}</span></button>
        @endif
    </x-slot:actions>
</x-ui::opportunity-card>
