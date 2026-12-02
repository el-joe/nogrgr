{{--
    Own product card (Tenant Panel Layout 12:13819 / 12:17880 card) on x-ui::product-card
    (square, contain): status chip (Already added / Hidden), featured / stock chips, sale
    chip, name, summary, the dark shopper-price box (UnitPricing::ownProduct — cost 0, no
    fixed shipping) and the light stock box, then the purple "Create your Ad" CTA (AI
    Advertising Studio, VEN-010c) or Edit, the active switch, edit and delete.
    Data: $product (StoreProduct, media + variants loaded), $price (Money).
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.own-products.manage');
    $canAd = (bool) $staff?->can('marketing.ads.manage') && \App\Modules\Ai\Support\AiActions::available(...\App\Modules\Ai\Support\AiActions::videoAd());
    $badge = $product->is_active ? [__('catalog::vendor.products.already_added'), 'purple'] : [__('catalog::vendor.products.hidden'), 'neutral'];
    $onSale = (bool) $product->sale_price?->isPositive();
    $variants = $product->variants->count();
    $tracked = (bool) $product->manage_stock && $product->stock !== null;
    $out = $tracked && (int) $product->stock <= 0;
    $low = ! $out && app(\App\Modules\Catalog\Services\Vendor\StoreStockService::class)->isLow($product);
    $image = \App\Modules\Catalog\Services\Vendor\OwnProductService::primaryImageUrl($product, 'card');
    $editUrl = vendor_route('catalog.own-products.edit', ['product' => $product->id]);
@endphp
<x-ui::product-card
    :image="$image"
    :name="$product->name"
    :href="$canManage ? $editUrl : null"
    :summary="$product->summary"
    :badge="$badge[0]"
    :badge-tone="$badge[1]"
    :chip-label="$onSale ? __('catalog::vendor.own.on_sale') : null"
    :chip-value="$onSale ? $product->price?->format() : null"
    :price-label="__('catalog::vendor.view.price')"
    :price="$price->format()"
    :price-hint="__('catalog::vendor.own.price_hint')"
    :side-label="__('catalog::vendor.edit.stock')"
    :side-value="$tracked ? number_format((int) $product->stock) : '∞'"
    :side-tone="$out ? 'danger' : null"
    :side-hint="trans_choice('catalog::vendor.own.variants_count', $variants, ['count' => $variants])"
    data-product-card="{{ $product->id }}"
>
    @if ($product->is_featured || $out || $low)
        <x-slot:badges>
            @if ($product->is_featured)
                <span class="ui-product-chip" data-tone="brand">{{ __('catalog::vendor.products.featured') }}</span>
            @endif
            @if ($out || $low)
                <span class="ui-product-chip" data-tone="danger">{{ $out ? __('catalog::vendor.products.out_of_stock') : __('catalog::vendor.own.low_stock') }}</span>
            @endif
        </x-slot:badges>
    @endif
    <x-slot:meta>
        <p class="text-xs text-ink-muted" dir="ltr">{{ $product->sku }}</p>
    </x-slot:meta>
    @if ($canManage || $canAd)
        <x-slot:actions>
            @if ($canAd)
                <button type="button" class="vnd-card-cta vnd-card-cta-purple" data-ad-studio-open data-product-id="{{ $product->id }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}"><x-ui::icon name="ad-magic" :size="22" />{{ __('catalog::opportunity_card.create_ad') }}</button>
            @elseif ($canManage)
                <a href="{{ $editUrl }}" class="vnd-card-cta"><x-ui::icon name="edit" :size="20" />{{ __('catalog::vendor.products.edit') }}</a>
            @endif
            @if ($canManage)
                <div class="flex items-center justify-between gap-2">
                    <x-ui::switch :name="'own_active_'.$product->id" field="is_active" :label="__('catalog::vendor.products.active')" :checked="$product->is_active" :url="vendor_route('catalog.own-products.active', ['product' => $product->id])" />
                    <div class="flex items-center gap-1">
                        <x-ui::icon-button icon="edit" size="sm" :href="$editUrl" :label="__('catalog::vendor.products.edit')" />
                        <x-ui::icon-button icon="trash" size="sm" :label="__('catalog::vendor.own.delete')" :data-confirm="__('catalog::vendor.own.delete_message')" :data-confirm-title="__('catalog::vendor.own.delete_title', ['name' => $product->name])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('catalog.own-products.destroy', ['product' => $product->id])" />
                    </div>
                </div>
            @endif
        </x-slot:actions>
    @endif
</x-ui::product-card>
