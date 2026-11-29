{{-- Souqify card cart button: add to cart (spinner → check, fly-to-cart) or a link to the product when it needs options / is sold out. --}}
@if (($picker ?? false) && $card->hasVariants && $card->inStock)
    {{-- Offers hub: options are picked in the shared variant picker; the link is the no-JS fallback. --}}
    <a href="{{ $card->url }}" class="{{ $class }} mo-press" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></a>
@elseif ($card->hasVariants || ! $card->inStock)
    <a href="{{ $card->url }}" class="{{ $class }} mo-press" aria-label="{{ $card->inStock ? __st('catalog.card.choose_options', ['name' => $card->name]) : __st('catalog.card.view', ['name' => $card->name]) }}"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></a>
@else
    <button type="button" class="{{ $class }} mo-press" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
        <span class="mo-state mo-state-idle"><span class="sq-ico sq-ico-cart-add" aria-hidden="true"></span></span>
        <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
        <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="20" /></span>
    </button>
@endif
