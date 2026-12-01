{{--
    Inventory card (VEN-016b, Tenant Panel Layout 12:17880): own product with an inline stock
    editor (product stock, or one field per variant) on x-ui::product-card. Data: $product, $price.
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.own-products.manage');
    $image = \App\Modules\Catalog\Services\Vendor\OwnProductService::primaryImageUrl($product);
    $badge = match (true) {
        (int) $product->stock <= 0 => [__('catalog::enums.store_product_filter.out_of_stock'), 'danger'],
        $product->min_stock > 0 && $product->stock <= $product->min_stock => [__('catalog::vendor.own.low_stock'), 'brand'],
        default => [null, 'purple'],
    };
@endphp
<x-ui::product-card
    :image="$image"
    :name="$product->name"
    :badge="$badge[0]"
    :badge-tone="$badge[1]"
>
    <x-slot:meta>
        <p class="text-sm text-ink-secondary" dir="ltr">{{ $product->sku }} · {{ $price->format() }}</p>
    </x-slot:meta>
    <x-slot:actions>
        <form method="POST" action="{{ vendor_route('catalog.own-products.stock', ['product' => $product->id]) }}" class="grid gap-4" data-ajax data-stock-form novalidate>
            @csrf
            @method('PATCH')
            @if ($product->variants->isEmpty())
                <x-ui::input :name="'stock'" :id="'stock-'.$product->id" type="number" min="0" :label="__('catalog::vendor.edit.stock')" :value="$product->stock" :disabled="! $canManage" dir="ltr" inputmode="numeric" />
            @else
                <div class="grid gap-2">
                    @foreach ($product->variants as $variant)
                        <x-ui::input :name="'variants['.$variant->id.']'" :id="'stock-'.$product->id.'-'.$variant->id" type="number" min="0" :label="$variant->title" :value="$variant->stock" :disabled="! $canManage" dir="ltr" inputmode="numeric" />
                    @endforeach
                </div>
            @endif
            @if ($canManage)
                <button type="submit" class="vnd-card-cta"><x-ui::icon name="check" :size="20" />{{ __('catalog::vendor.own.save_stock') }}</button>
            @endif
        </form>
    </x-slot:actions>
</x-ui::product-card>
