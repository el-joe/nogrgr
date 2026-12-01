{{--
    Opportunity card (Tenant Panel Layout 12:12050 card; corrected square variant 296:39553)
    on x-ui::product-card: "Already added" chip, sales chip, name, summary, central cost +
    stock, then "Add to store" / "Already added — markets".
    Data: $product (central Product), $added (bool).
--}}
<x-ui::product-card
    :image="$product->media->first()?->url()"
    :name="$product->name"
    :summary="$product->summary"
    :badge="$added ? __('catalog::vendor.opportunities.already') : null"
    :chip-label="$product->sold_count > 0 ? __('catalog::vendor.opportunities.sold') : null"
    :chip-value="$product->sold_count > 0 ? number_format($product->sold_count) : null"
    :price-label="__('catalog::vendor.opportunities.cost')"
    :price="$product->costBasis()->format()"
    :price-hint="__('catalog::vendor.opportunities.cost_hint')"
    :side-label="__('catalog::vendor.opportunities.in_stock')"
    :side-value="number_format($product->stock)"
    :side-hint="$product->published_at?->diffForHumans()"
>
    <x-slot:actions>
        <button type="button" class="vnd-card-cta" data-remote-modal="markets-modal" data-url="{{ vendor_route('catalog.opportunities.markets', ['central' => $product->id]) }}" @if ($added) data-added @endif>
            <x-ui::icon :name="$added ? 'globe' : 'plus'" :size="20" />{{ $added ? __('catalog::vendor.opportunities.view_markets') : __('catalog::vendor.opportunities.add') }}
        </button>
    </x-slot:actions>
</x-ui::product-card>
