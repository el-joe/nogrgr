{{--
    VEN-012b "Translate with AI" header button of the own-product form: opens the shared
    Translate modal (#product-translate-modal, ai::vendor.product-actions.translate — the
    same one as the product card ⋯ menu, decision #218). The modal itself shows the
    disabled states (no other store language, provider unavailable) with the reason.
    Data (view composer): $product, $aiCanManage.
--}}
@php($aiCanManage ??= false)
@if ($aiCanManage)
    <button type="button" class="vnd-cta vnd-cta-outline flex-1 sm:flex-none sm:px-5" data-remote-modal="product-translate-modal" data-url="{{ vendor_route($product->isOwn() ? 'catalog.own-products.actions.translate' : 'catalog.products.actions.translate', ['product' => $product->id]) }}"><x-ui::icon name="aia-translate" :size="20" />{{ __('ai::product_translation.translate') }}</button>
@endif
