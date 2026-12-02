{{--
    Inventory card (VEN-016b, Tenant Panel Layout 12:17880 card, mobile 12:23071) on
    x-ui::product-card: status / stock chips, name, the dark price box and the light stock
    box, the purple "Create your Ad" CTA, then the inline stock editor — stock (or one field
    per variant), minimum stock (low-stock alert; empty = store threshold) and the "Manage
    stock" switch (saved at once). PATCH own-products/{id}/stock answers
    {stock, min_stock, manage_stock, low_stock}; panels/vendor/catalog-lists.js refreshes the
    card in place. Data: $product, $price.
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.own-products.manage');
    $canAd = (bool) $staff?->can('marketing.ads.manage') && \App\Modules\Ai\Support\AiActions::available(...\App\Modules\Ai\Support\AiActions::videoAd());
    $image = \App\Modules\Catalog\Services\Vendor\OwnProductService::primaryImageUrl($product, 'card');
    $tracked = (bool) $product->manage_stock;
    $out = $tracked && (int) $product->stock <= 0;
    $low = ! $out && app(\App\Modules\Catalog\Services\Vendor\StoreStockService::class)->isLow($product);
    $variants = $product->variants;
    $threshold = app(\App\Modules\Catalog\Services\Vendor\StoreStockService::class)->threshold();
@endphp
<x-ui::product-card
    :image="$image"
    :name="$product->name"
    :href="$canManage ? vendor_route('catalog.own-products.edit', ['product' => $product->id]) : null"
    :badge="$product->is_active ? __('catalog::vendor.products.already_added') : __('catalog::vendor.products.hidden')"
    :badge-tone="$product->is_active ? 'purple' : 'neutral'"
    :price-label="__('catalog::vendor.view.price')"
    :price="$price->format()"
    :price-hint="__('catalog::vendor.own.price_hint')"
    :side-label="__('catalog::vendor.edit.stock')"
    :side-value="$tracked ? number_format((int) $product->stock) : '∞'"
    :side-tone="$out ? 'danger' : null"
    :side-hint="trans_choice('catalog::vendor.own.variants_count', $variants->count(), ['count' => $variants->count()])"
    data-inventory-card="{{ $product->id }}"
>
    <x-slot:badges>
        <span class="ui-product-chip" @if (! ($out || $low)) hidden @endif data-tone="danger" data-stock-chip data-out="{{ __('catalog::vendor.products.out_of_stock') }}" data-low="{{ __('catalog::vendor.own.low_stock') }}">{{ $out ? __('catalog::vendor.products.out_of_stock') : __('catalog::vendor.own.low_stock') }}</span>
    </x-slot:badges>
    <x-slot:meta>
        <p class="text-xs text-ink-muted" dir="ltr">{{ $product->sku }}</p>
    </x-slot:meta>
    <x-slot:actions>
        @if ($canAd)
            <button type="button" class="vnd-card-cta vnd-card-cta-purple" data-ad-studio-open data-product-id="{{ $product->id }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}"><x-ui::icon name="ad-magic" :size="22" />{{ __('catalog::opportunity_card.create_ad') }}</button>
        @endif
        <form method="POST" action="{{ vendor_route('catalog.own-products.stock', ['product' => $product->id]) }}" class="vnd-stock-editor" data-inventory-form novalidate>
            <x-ui::switch :name="'manage_stock_'.$product->id" :id="'manage-stock-'.$product->id" :label="__('catalog::vendor.own.fields.manage_stock')" :checked="$tracked" :disabled="! $canManage" data-manage-stock />
            <div @class(['grid gap-3', 'opacity-50' => ! $tracked]) data-stock-fields>
                @if ($variants->isEmpty())
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui::input name="stock" :id="'stock-'.$product->id" type="number" min="0" :label="__('catalog::vendor.edit.stock')" :value="$product->stock" :disabled="! $canManage || ! $tracked" dir="ltr" inputmode="numeric" />
                        <x-ui::input name="min_stock" :id="'min-stock-'.$product->id" type="number" min="0" :label="__('catalog::vendor.own.min_stock')" :value="$product->min_stock ?: null" :placeholder="(string) $threshold" :disabled="! $canManage || ! $tracked" dir="ltr" inputmode="numeric" />
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-3">
                        @foreach ($variants as $variant)
                            <x-ui::input :name="'variants['.$variant->id.']'" :id="'stock-'.$product->id.'-'.$variant->id" type="number" min="0" :label="$variant->title" :value="$variant->stock" :disabled="! $canManage || ! $tracked" dir="ltr" inputmode="numeric" />
                        @endforeach
                        <x-ui::input name="min_stock" :id="'min-stock-'.$product->id" type="number" min="0" :label="__('catalog::vendor.own.min_stock')" :value="$product->min_stock ?: null" :placeholder="(string) $threshold" :disabled="! $canManage || ! $tracked" dir="ltr" inputmode="numeric" />
                    </div>
                @endif
            </div>
            @if ($canManage)
                <x-ui::button type="submit" variant="secondary" size="lg" icon="check" block :disabled="! $tracked" data-stock-save>{{ __('catalog::vendor.own.save_stock') }}</x-ui::button>
            @endif
        </form>
    </x-slot:actions>
</x-ui::product-card>
