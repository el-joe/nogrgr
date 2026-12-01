{{--
    Imported product card (Tenant Panel Layout 12:13010) on x-ui::product-card (square, contain): status chip, profit chip,
    name, summary, "cost to your customer's door" (cheapest destination, Commerce\Pricing)
    and the store profit, then the edit CTA and the store actions (active / featured
    switches, price list, shipping details, remove).
    Data: $product (StoreProduct), $view (StoreProductView), $cheapest (StorePriceRow|null).
--}}
@php
    $badge = match (true) {
        ! $view->available => [__('catalog::vendor.products.unavailable'), 'danger'],
        ! $product->is_active => [__('catalog::vendor.products.hidden'), 'neutral'],
        (bool) $product->is_featured => [__('catalog::vendor.products.featured'), 'brand'],
        default => [null, 'purple'],
    };
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
@endphp
<x-ui::product-card
    :image="$view->primaryImageUrl()"
    :name="$view->name"
    :summary="$view->summary"
    :badge="$badge[0]"
    :badge-tone="$badge[1]"
    :chip-label="$cheapest ? __('catalog::vendor.products.margin_chip') : null"
    :chip-value="$cheapest ? number_format($cheapest->marginPercent(), 1).'%' : null"
    :price-label="__('catalog::vendor.products.door_price')"
    :price="$cheapest?->price->format() ?? '—'"
    :price-hint="__('catalog::vendor.products.door_price_hint')"
    :side-label="__('catalog::vendor.products.your_profit')"
    :side-value="$cheapest?->profit->format() ?? '—'"
    :side-hint="__('catalog::vendor.products.stock', ['count' => number_format($view->stock)])"
    data-product-card="{{ $product->id }}"
>
    <x-slot:meta>
        <p class="text-xs text-ink-muted" dir="ltr">{{ $view->sku }}</p>
        @if ($cheapest === null)
            <p class="text-xs text-warning">{{ __('catalog::vendor.products.no_countries') }}</p>
        @endif
    </x-slot:meta>
    <x-slot:actions>
        <a href="{{ vendor_route('catalog.products.edit', ['product' => $product->id]) }}" class="vnd-card-cta"><x-ui::icon name="edit" :size="20" />{{ __('catalog::vendor.products.edit') }}</a>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-4">
                <x-ui::switch :name="'is_active_'.$product->id" field="is_active" :label="__('catalog::vendor.products.active')" :checked="$product->is_active" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.active', ['product' => $product->id]) : null" />
                <x-ui::switch :name="'is_featured_'.$product->id" field="is_featured" :label="__('catalog::vendor.products.featured')" :checked="$product->is_featured" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.featured', ['product' => $product->id]) : null" />
            </div>
            <x-ui::row-actions :label="__('catalog::vendor.products.actions', ['name' => $view->name])">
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
