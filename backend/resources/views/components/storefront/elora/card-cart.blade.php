{{-- Quick-add button of the Elora wide card (media corner on desktop; price row in the phone Trending v2 layout). --}}
@props(['card', 'class' => ''])
@if ($card->hasVariants && $card->inStock)
    {{-- Variant products open the option picker (x-sf::variant-picker theme="elora", catalog/variant-picker.js); the link is the no-JS fallback. --}}
    <a href="{{ $card->url }}" class="elo-card-cart mo-press {{ $class }}" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><x-ui::icon name="cart-add" :size="24" /></a>
@elseif (! $card->inStock)
    <button type="button" class="elo-card-cart {{ $class }}" disabled aria-disabled="true" title="{{ __st('catalog.card.out_of_stock') }}" aria-label="{{ __st('catalog.card.out_of_stock') }}: {{ $card->name }}"><x-ui::icon name="cart-add" :size="24" /></button>
@else
    <button type="button" class="elo-card-cart mo-press {{ $class }}" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
        <span class="mo-state mo-state-idle"><x-ui::icon name="cart-add" :size="24" /></span>
        <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
        <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="22" /></span>
    </button>
@endif
