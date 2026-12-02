{{--
    Imported product card (Tenant Panel Layout 12:12968 card 12:12988) on x-ui::product-card
    (square, contain — VCard/Product 296:39553): "Already added" chip (every imported product
    is in the store; Hidden / Unavailable replace it), featured / low-stock chips, the glass
    "Cheaper than market by low% – high%" chip (OpportunityScore band of the cheapest
    destination margin), name, summary, the dark "Cost to your customer's door" box (cheapest
    destination, Commerce\Pricing) and the light "Average cheaper than market" box, then the
    purple "Create your Ad" CTA (AI Advertising Studio, VEN-010c) and the store controls
    (active / featured switches, edit, price list, shipping details, request change, remove).
    Data: $product (StoreProduct), $view (StoreProductView), $cheapest (StorePriceRow|null).
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
    $canAd = (bool) $staff?->can('marketing.ads.manage') && \App\Modules\Ai\Support\AiActions::available(...\App\Modules\Ai\Support\AiActions::videoAd());
    $band = $cheapest ? \App\Modules\Catalog\Support\OpportunityScore::belowMarket($cheapest->marginPercent()) : null;
    $bandLabel = $band ? $band['low'].'% – '.$band['high'].'%' : null;
    $badge = match (true) {
        ! $view->available => [__('catalog::vendor.products.unavailable'), 'danger'],
        ! $product->is_active => [__('catalog::vendor.products.hidden'), 'neutral'],
        default => [__('catalog::vendor.products.already_added'), 'purple'],
    };
    $stock = $product->stock !== null ? (int) $product->stock : $view->stock;
    $outOfStock = $product->stock !== null && (int) $product->stock <= 0;
    $lowStock = $outOfStock || app(\App\Modules\Catalog\Services\Vendor\StoreStockService::class)->isLow($product);
    $image = $view->cardImageUrl();
    $tenant = tenant();
    $storeUrl = ($tenant instanceof \App\Modules\Platform\Models\Tenant ? \App\Modules\Platform\Services\StoreSettingsService::storeUrl($tenant) : rtrim(url('/'), '/'))
        .route('storefront.product', ['product' => $product->id], false);
@endphp
<x-ui::product-card
    :image="$image"
    :name="$view->name"
    :href="vendor_route('catalog.products.edit', ['product' => $product->id])"
    :summary="$view->summary"
    :badge="$badge[0]"
    :badge-tone="$badge[1]"
    :chip-label="$bandLabel ? __('catalog::vendor.products.cheaper_chip') : null"
    :chip-value="$bandLabel"
    :price-label="__('catalog::vendor.products.door_price')"
    :price="$cheapest?->price->format() ?? '—'"
    :price-hint="__('catalog::vendor.products.door_price_hint')"
    :side-label="$bandLabel ? __('catalog::vendor.products.below_market') : __('catalog::vendor.products.your_profit')"
    :side-value="$bandLabel ?? ($cheapest?->profit->format() ?? '—')"
    :side-hint="$bandLabel ? __('catalog::vendor.products.below_market_hint') : __('catalog::vendor.products.stock', ['count' => number_format($stock)])"
    data-product-card="{{ $product->id }}"
>
    @if ($product->is_featured || $lowStock)
        <x-slot:badges>
            @if ($product->is_featured)
                <span class="ui-product-chip" data-tone="brand" data-featured-chip>{{ __('catalog::vendor.products.featured') }}</span>
            @endif
            @if ($lowStock)
                <span class="ui-product-chip" data-tone="danger">{{ $outOfStock ? __('catalog::vendor.products.out_of_stock') : __('catalog::vendor.own.low_stock') }}</span>
            @endif
        </x-slot:badges>
    @endif
    <x-slot:meta>
        <p class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
            <span dir="ltr">{{ $view->sku }}</span>
            <span>{{ __('catalog::vendor.products.stock', ['count' => number_format($stock)]) }}</span>
        </p>
        @if ($cheapest === null)
            <p class="text-xs text-warning">{{ __('catalog::vendor.products.no_countries') }}</p>
        @endif
    </x-slot:meta>
    <x-slot:actions>
        @if ($canAd)
            <button type="button" class="vnd-card-cta vnd-card-cta-purple" data-ad-studio-open data-product-id="{{ $product->id }}" data-product-name="{{ $view->name }}" data-product-image="{{ $image }}"><x-ui::icon name="ad-magic" :size="22" />{{ __('catalog::opportunity_card.create_ad') }}</button>
        @else
            <a href="{{ vendor_route('catalog.products.edit', ['product' => $product->id]) }}" class="vnd-card-cta"><x-ui::icon name="edit" :size="20" />{{ __('catalog::vendor.products.edit') }}</a>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-4">
                <x-ui::switch :name="'is_active_'.$product->id" field="is_active" :label="__('catalog::vendor.products.active')" :checked="$product->is_active" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.active', ['product' => $product->id]) : null" />
                <x-ui::switch :name="'is_featured_'.$product->id" field="is_featured" :label="__('catalog::vendor.products.featured')" :checked="$product->is_featured" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.featured', ['product' => $product->id]) : null" />
            </div>
            <x-ui::row-actions :label="__('catalog::vendor.products.actions', ['name' => $view->name])">
                @if ($product->is_active && $view->available)
                    <x-ui::dropdown-item icon="store" :href="$storeUrl" target="_blank" rel="noopener">{{ __('catalog::vendor.products.view_on_store') }}</x-ui::dropdown-item>
                @endif
                <x-ui::dropdown-item icon="edit" :href="vendor_route('catalog.products.edit', ['product' => $product->id])">{{ __('catalog::vendor.products.edit') }}</x-ui::dropdown-item>
                @if ($canAd)
                    <x-ui::dropdown-item icon="ad-magic" data-ad-studio-open :data-product-id="$product->id" :data-product-name="$view->name" :data-product-image="$image">{{ __('catalog::opportunity_card.create_ad') }}</x-ui::dropdown-item>
                @endif
                <x-ui::dropdown-item icon="percent" data-remote-modal="price-list-modal" :data-url="vendor_route('catalog.products.price-list', ['product' => $product->id])">{{ __('catalog::vendor.price_list.open') }}</x-ui::dropdown-item>
                <x-ui::dropdown-item icon="truck" data-remote-modal="shipping-modal" :data-url="vendor_route('catalog.products.shipping', ['product' => $product->id])">{{ __('catalog::vendor.shipping.open') }}</x-ui::dropdown-item>
                @if ($canManage)
                    <x-ui::dropdown-item icon="message" data-remote-modal="edit-request-modal" :data-url="vendor_route('catalog.edit-requests.form', ['product' => $product->id])">{{ __('catalog::vendor.edit_requests.request_change') }}</x-ui::dropdown-item>
                    <x-ui::dropdown-divider />
                    <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('catalog::vendor.products.remove_message')" :data-confirm-title="__('catalog::vendor.products.remove_title', ['name' => $view->name])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('catalog.products.destroy', ['product' => $product->id])">{{ __('catalog::vendor.products.remove') }}</x-ui::dropdown-item>
                @endif
            </x-ui::row-actions>
        </div>
    </x-slot:actions>
</x-ui::product-card>
