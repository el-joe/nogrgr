{{--
    Imported product card (Tenant Panel Layout 12:12968 card 12:12988) on x-ui::product-card
    (square, contain — VCard/Product 296:39553): "Already added" chip (every imported product
    is in the store; Hidden / Unavailable replace it), featured / low-stock chips, the glass
    "Cheaper than market by low% – high%" chip bottom-start over the image (OpportunityScore
    band of the cheapest destination margin), name, 3-line summary (else the description),
    the dark "Cost to your customer's door" box (cheapest destination, Commerce\Pricing) and
    the light "Average cheaper than market" box, then the purple "Create your Ad" CTA (AI
    Advertising Studio, VEN-010c) — ALWAYS shown, disabled with the reason when ads are not
    available — and the store controls: active / featured switches and the ⋯ menu of the
    approved design 338:10186 (decision #218): View on store · Edit · Create your Ad ·
    Generate social media posts (View / regenerate once saved) · Fetch AI price data (View AI
    price data once saved) · Translate · Share · Price list · Shipping details · Request a
    change · Remove from store. Items the role cannot use are disabled with the reason
    (ProductActionMenu), never hidden; an AI item whose provider cannot run opens its modal in
    the designed "disabled with reason" state (reason also as tooltip). The AI / share items open the shared remote modals
    (ai::vendor.product-actions.modals).
    Data: $product (StoreProduct), $view (StoreProductView), $cheapest (StorePriceRow|null).
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
    $actions = \App\Modules\Ai\Support\ProductActionMenu::state($product);
    $adReason = $actions['ad']['reason'];
    $adOpens = $adReason !== (string) __('ai::actions.menu.no_ads_permission');
    $adUrl = vendor_route('marketing.ads.studio', ['product' => $product->id]);
    $actionUrl = fn (string $action): string => vendor_route('catalog.products.actions.'.$action, ['product' => $product->id]);
    $summary = $view->summary ?: \Illuminate\Support\Str::limit(trim(strip_tags((string) $view->description)), 220);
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
    :summary="$summary ?: null"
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
        {{-- Always shown (decision #218); opens the "Create your Ad" studio (decision #219), which shows the
             disabled-with-reason state itself (345:12963) — only staff without marketing.ads.manage get a disabled button. --}}
        @if ($adOpens)
            <button type="button" class="vnd-card-cta vnd-card-cta-purple" data-remote-modal="ad-studio-modal" data-url="{{ $adUrl }}" @if ($adReason) title="{{ $adReason }}" data-ai-unavailable @endif><x-ui::icon name="ad-magic" :size="22" />{{ __('catalog::opportunity_card.create_ad') }}</button>
        @else
            <button type="button" class="vnd-card-cta vnd-card-cta-purple" disabled aria-disabled="true" title="{{ $adReason }}" data-ai-unavailable><x-ui::icon name="ad-magic" :size="22" />{{ __('catalog::opportunity_card.create_ad') }}</button>
            @include('ai::partials.unavailable', ['reason' => $adReason])
        @endif
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-4">
                <x-ui::switch :name="'is_active_'.$product->id" field="is_active" :label="__('catalog::vendor.products.active')" :checked="$product->is_active" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.active', ['product' => $product->id]) : null" />
                <x-ui::switch :name="'is_featured_'.$product->id" field="is_featured" :label="__('catalog::vendor.products.featured')" :checked="$product->is_featured" :disabled="! $canManage" :url="$canManage ? vendor_route('catalog.products.featured', ['product' => $product->id]) : null" />
            </div>
            <x-ui::row-actions :label="__('catalog::vendor.products.actions', ['name' => $view->name])" :width="300" class="vnd-card-menu">
                <x-ui::dropdown-item icon="store" :href="$product->is_active && $view->available ? $storeUrl : null" target="_blank" rel="noopener" :reason="$product->is_active && $view->available ? null : __($view->available ? 'ai::actions.share.hidden' : 'ai::actions.share.unavailable')">{{ __('catalog::vendor.products.view_on_store') }}</x-ui::dropdown-item>
                <x-ui::dropdown-item icon="edit" :href="vendor_route('catalog.products.edit', ['product' => $product->id])">{{ __('catalog::vendor.products.edit') }}</x-ui::dropdown-item>
                @if ($adOpens)
                    <x-ui::dropdown-item icon="ad-magic" data-remote-modal="ad-studio-modal" :data-url="$adUrl" :title="$adReason" :data-ai-unavailable="$adReason !== null">{{ __('catalog::opportunity_card.create_ad') }}</x-ui::dropdown-item>
                @else
                    <x-ui::dropdown-item icon="ad-magic" :reason="$adReason">{{ __('catalog::opportunity_card.create_ad') }}</x-ui::dropdown-item>
                @endif
                @foreach (['social' => ['sparkles', $actions['social']['saved'] ? 'ai::actions.menu.social_view' : 'ai::tools.social.open'], 'price' => ['tag', $actions['price']['saved'] ? 'ai::actions.menu.price_view' : 'ai::tools.price_finder.open'], 'translate' => ['aia-translate', 'ai::actions.menu.translate'], 'share' => ['sh-share', 'ai::actions.menu.share']] as $action => [$icon, $label])
                    @if (\App\Modules\Ai\Support\ProductActionMenu::opens($actions[$action]))
                        <x-ui::dropdown-item :icon="$icon" :data-remote-modal="'product-'.$action.'-modal'" :data-url="$actionUrl($action)" :data-ai-menu="$action" :title="$actions[$action]['reason']" :data-ai-unavailable="$actions[$action]['reason'] !== null">{{ __($label) }}</x-ui::dropdown-item>
                    @else
                        <x-ui::dropdown-item :icon="$icon" :reason="$actions[$action]['reason']" :data-ai-menu="$action">{{ __($label) }}</x-ui::dropdown-item>
                    @endif
                @endforeach
                <x-ui::dropdown-item icon="percent" data-remote-modal="price-list-modal" :data-url="vendor_route('catalog.products.price-list', ['product' => $product->id])">{{ __('catalog::vendor.price_list.open') }}</x-ui::dropdown-item>
                <x-ui::dropdown-item icon="truck" data-remote-modal="shipping-modal" :data-url="vendor_route('catalog.products.shipping', ['product' => $product->id])">{{ __('catalog::vendor.shipping.open') }}</x-ui::dropdown-item>
                @if ($canManage)
                    <x-ui::dropdown-item icon="message" data-remote-modal="edit-request-modal" :data-url="vendor_route('catalog.edit-requests.form', ['product' => $product->id])">{{ __('catalog::vendor.edit_requests.request_change') }}</x-ui::dropdown-item>
                    <x-ui::dropdown-divider />
                    <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('catalog::vendor.products.remove_message')" :data-confirm-title="__('catalog::vendor.products.remove_title', ['name' => $view->name])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('catalog.products.destroy', ['product' => $product->id])">{{ __('catalog::vendor.products.remove') }}</x-ui::dropdown-item>
                @else
                    <x-ui::dropdown-item icon="message" :reason="__('ai::actions.menu.no_permission')">{{ __('catalog::vendor.edit_requests.request_change') }}</x-ui::dropdown-item>
                    <x-ui::dropdown-divider />
                    <x-ui::dropdown-item icon="trash" tone="danger" :reason="__('ai::actions.menu.no_permission')">{{ __('catalog::vendor.products.remove') }}</x-ui::dropdown-item>
                @endif
            </x-ui::row-actions>
        </div>
    </x-slot:actions>
</x-ui::product-card>
