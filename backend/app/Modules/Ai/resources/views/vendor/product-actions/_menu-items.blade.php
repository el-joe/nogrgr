{{--
    Shared items of the product card ⋯ menu (approved design 338:10186, decision #218) for
    imported (catalog::vendor.products._card) and own (catalog::vendor.own._card) products:
    View on store · Edit · Create your Ad · Generate social media posts · Fetch AI price data ·
    Translate · Share. State per item from ProductActionMenu (disabled with reason, never
    hidden); the AI / share items open the remote modals of ai::vendor.product-actions.modals.
    Data: $product (StoreProduct), $storeUrl (storefront page), $storeReason (null = live),
    $editUrl (null = no Edit item).
--}}
@php
    $actions = \App\Modules\Ai\Support\ProductActionMenu::state($product);
    $prefix = $product->isOwn() ? 'catalog.own-products.' : 'catalog.products.';
    $adReason = $actions['ad']['reason'];
    $adUrl = vendor_route('marketing.ads.studio', ['product' => $product->id]);
@endphp
<x-ui::dropdown-item icon="store" :href="$storeReason === null ? $storeUrl : null" target="_blank" rel="noopener" :reason="$storeReason">{{ __('catalog::vendor.products.view_on_store') }}</x-ui::dropdown-item>
@if ($editUrl ?? null)
    <x-ui::dropdown-item icon="edit" :href="$editUrl">{{ __('catalog::vendor.products.edit') }}</x-ui::dropdown-item>
@endif
@if ($adReason !== (string) __('ai::actions.menu.no_ads_permission'))
    <x-ui::dropdown-item icon="ad-magic" data-remote-modal="ad-studio-modal" :data-url="$adUrl" :title="$adReason" :data-ai-unavailable="$adReason !== null">{{ __('catalog::opportunity_card.create_ad') }}</x-ui::dropdown-item>
@else
    <x-ui::dropdown-item icon="ad-magic" :reason="$adReason">{{ __('catalog::opportunity_card.create_ad') }}</x-ui::dropdown-item>
@endif
@foreach (['social' => ['sparkles', $actions['social']['saved'] ? 'ai::actions.menu.social_view' : 'ai::tools.social.open'], 'price' => ['tag', $actions['price']['saved'] ? 'ai::actions.menu.price_view' : 'ai::tools.price_finder.open'], 'translate' => ['aia-translate', 'ai::actions.menu.translate'], 'share' => ['sh-share', 'ai::actions.menu.share']] as $action => [$icon, $label])
    @if (\App\Modules\Ai\Support\ProductActionMenu::opens($actions[$action]))
        <x-ui::dropdown-item :icon="$icon" :data-remote-modal="'product-'.$action.'-modal'" :data-url="vendor_route($prefix.'actions.'.$action, ['product' => $product->id])" :data-ai-menu="$action" :title="$actions[$action]['reason']" :data-ai-unavailable="$actions[$action]['reason'] !== null">{{ __($label) }}</x-ui::dropdown-item>
    @else
        <x-ui::dropdown-item :icon="$icon" :reason="$actions[$action]['reason']" :data-ai-menu="$action">{{ __($label) }}</x-ui::dropdown-item>
    @endif
@endforeach
