{{--
    New central product card (VEN-011) — client "New in products" grid 12:13819 (decision #101)
    on x-ui::product-card (square, contain): purple "New" chip, name, summary, the dark price
    box (central price, before markup and shipping) and the light stock box, then the preview
    square + the purple full-width "Add to store" (client "Create your Ad" slot).
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.products.manage');
@endphp
<x-ui::product-card
    :image="$product->media->first()?->url()"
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
                <x-ui::button size="xl" icon="plus" class="vnd-card-cta-ad flex-1" data-import-one :data-url="vendor_route('catalog.products.new.import')" :data-id="$product->id">{{ __('catalog::vendor.new.add') }}</x-ui::button>
            @endif
        </div>
    </x-slot:actions>
</x-ui::product-card>
