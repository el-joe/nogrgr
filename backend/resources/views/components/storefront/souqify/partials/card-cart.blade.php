{{--
    Souqify card cart button, same behaviour as every Elora card: a product with options opens
    the shared variant picker (footer/souqify, catalog/variant-picker.js; the link is the no-JS
    fallback), a simple product is added directly (spinner → check, fly-to-cart, catalog/cart.js),
    a sold-out one is an inert button. Inputs: $card, $class.
--}}
@if ($card->hasVariants && $card->inStock)
    <a href="{{ $card->url }}" class="{{ $class }} mo-press" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></a>
@elseif (! $card->inStock)
    <button type="button" class="{{ $class }}" disabled aria-disabled="true" title="{{ __st('catalog.card.out_of_stock') }}" aria-label="{{ __st('catalog.card.out_of_stock') }}: {{ $card->name }}"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></button>
@else
    <button type="button" class="{{ $class }} mo-press" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
        <span class="mo-state mo-state-idle"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></span>
        <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
        <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="20" /></span>
    </button>
@endif
