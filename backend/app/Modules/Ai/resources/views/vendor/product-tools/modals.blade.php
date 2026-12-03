{{--
    Product AI tools modals of a product page (decisions #187 / #218): the same remote modal
    containers as the product card ⋯ menu (ai::vendor.product-actions.modals — social posts,
    price data, translate, share; one implementation for card and page) and the AI
    Advertising Studio for this product.
--}}
@include('ai::vendor.product-actions.modals')

{{-- VEN-010c AI Advertising Studio (video ad wizard) for this product. --}}
@include('ai::vendor.ad-studio.modal', ['product' => $product ?? null])
