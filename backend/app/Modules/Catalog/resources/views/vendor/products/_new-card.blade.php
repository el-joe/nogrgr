{{--
    New central product card (VEN-011) — client "New in products" grid 12:13819 (decision #101)
    on x-ui::product-card (square, contain): purple "New" chip, name, summary, the dark price
    box (central price, before markup and shipping) and the light stock box, then the preview
    square + the purple full-width "Add to store" (client "Create your Ad" slot). With
    $adFlow (dashboard "New in products", Figma 12:11267) the CTA is "Add to store & create
    your Ad": import, then the AI Advertising Studio opens on the new store product.
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
    $withAd = ($adFlow ?? false) && (bool) $staff?->can('marketing.ads.manage') && \App\Modules\Ai\Services\Tools\OpenAiTools::configured();
    $image = $product->media->first()?->url();
@endphp
<x-ui::product-card
    :image="$image"
    :name="$product->name"
    :summary="$product->summary"
    :badge="__('catalog::vendor.new.badge')"
    :price-label="__('catalog::vendor.new.cost')"
    :price="$product->costBasis()->format()"
    :price-hint="__('catalog::vendor.new.cost_hint')"
    :side-label="__('catalog::vendor.new.stock')"
    :side-value="number_format((int) $product->stock)"
    :side-hint="__('catalog::vendor.new.stock_hint')"
>
    <x-slot:actions>
        <div class="flex gap-2">
            <x-ui::button variant="secondary" size="xl" icon="eye" class="ui-btn-square w-14 shrink-0" data-remote-modal="new-preview-modal" :data-url="vendor_route('catalog.products.new.show', ['central' => $product->id])" :data-preview-id="$product->id" :aria-label="__('catalog::vendor.new.preview_named', ['name' => $product->name])" :title="__('catalog::vendor.new.preview')"><span class="sr-only">{{ __('catalog::vendor.new.preview') }}</span></x-ui::button>
            @if ($canManage)
                @if ($withAd)
                    <x-ui::button size="xl" icon="ad-magic" class="vnd-card-cta-ad flex-1" data-import-one data-then-ad :data-url="vendor_route('catalog.products.new.import')" :data-id="$product->id" :data-product-name="$product->name" :data-product-image="$image"><span data-label>{{ __('catalog::opportunity_card.add_and_ad') }}</span></x-ui::button>
                @else
                    <x-ui::button size="xl" icon="plus" class="vnd-card-cta-ad flex-1" data-import-one :data-url="vendor_route('catalog.products.new.import')" :data-id="$product->id">{{ __('catalog::vendor.new.add') }}</x-ui::button>
                @endif
            @endif
        </div>
    </x-slot:actions>
</x-ui::product-card>
