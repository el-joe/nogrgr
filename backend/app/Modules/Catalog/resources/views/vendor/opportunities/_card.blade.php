{{--
    Opportunity card (Tenant Panel Layout 12:12050 card; square media variant 296:39553) on
    x-ui::opportunity-card: "Already added" / "Cheaper than market by" pills, tag chips
    (category · trend · competition), best markets, the four stat rings, Your cost / Below
    market / Recommended markup, then "Add to store" / "Already added — markets".
    Data: $product (central Product), $added (bool), $insight (OpportunityInsightData,
    OpportunitiesDataTable).
--}}
<x-ui::opportunity-card
    :image="$product->primaryImageUrl() ?? $product->media->first()?->url()"
    :name="$product->name"
    :summary="$product->summary"
    :insight="$insight"
    :added="$added"
>
    <x-slot:actions>
        <button type="button" class="vnd-card-cta" data-remote-modal="markets-modal" data-url="{{ vendor_route('catalog.opportunities.markets', ['central' => $product->id]) }}" @if ($added) data-added @endif>
            <x-ui::icon :name="$added ? 'globe' : 'plus'" :size="20" />{{ $added ? __('catalog::vendor.opportunities.view_markets') : __('catalog::vendor.opportunities.add') }}
        </button>
    </x-slot:actions>
</x-ui::opportunity-card>
