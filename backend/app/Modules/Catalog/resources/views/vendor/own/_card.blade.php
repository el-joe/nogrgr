{{--
    Own product card (Tenant Panel Layout 12:13462 / 12:13819) on x-ui::product-card (square,
    contain): status chip, sale chip, name, summary, shopper price (UnitPricing::ownProduct —
    cost 0, no fixed shipping) and stock, edit CTA, active switch, delete.
    Data: $product (StoreProduct, media + variants loaded), $price (Money).
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.own-products.manage');
    $badge = match (true) {
        ! $product->is_active => [__('catalog::vendor.products.hidden'), 'neutral'],
        (bool) $product->is_featured => [__('catalog::vendor.products.featured'), 'brand'],
        default => [null, 'purple'],
    };
    $onSale = (bool) $product->sale_price?->isPositive();
    $variants = $product->variants->count();
@endphp
<x-ui::product-card
    :image="\App\Modules\Catalog\Services\Vendor\OwnProductService::primaryImageUrl($product)"
    :name="$product->name"
    :summary="$product->summary"
    :badge="$badge[0]"
    :badge-tone="$badge[1]"
    :chip-label="$onSale ? __('catalog::vendor.own.on_sale') : null"
    :chip-value="$onSale ? $product->price?->format() : null"
    :price-label="__('catalog::vendor.products.door_price')"
    :price="$price->format()"
    :price-hint="__('catalog::vendor.own.price_hint')"
    :side-label="__('catalog::vendor.edit.stock')"
    :side-value="number_format((int) $product->stock)"
    :side-tone="(int) $product->stock <= 0 ? 'danger' : null"
    :side-hint="trans_choice('catalog::vendor.own.variants_count', $variants, ['count' => $variants])"
>
    @if ($canManage)
        <x-slot:actions>
            <a href="{{ vendor_route('catalog.own-products.edit', ['product' => $product->id]) }}" class="vnd-card-cta"><x-ui::icon name="edit" :size="20" />{{ __('catalog::vendor.products.edit') }}</a>
            <div class="flex items-center justify-between gap-2">
                <x-ui::switch :name="'own_active_'.$product->id" field="is_active" :label="__('catalog::vendor.products.active')" :checked="$product->is_active" :url="vendor_route('catalog.own-products.active', ['product' => $product->id])" />
                <x-ui::icon-button icon="trash" size="sm" :label="__('catalog::vendor.own.delete')" :data-confirm="__('catalog::vendor.own.delete_message')" :data-confirm-title="__('catalog::vendor.own.delete_title', ['name' => $product->name])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('catalog.own-products.destroy', ['product' => $product->id])" />
            </div>
        </x-slot:actions>
    @endif
</x-ui::product-card>
