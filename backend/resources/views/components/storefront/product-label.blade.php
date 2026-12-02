{{--
    Product label (decision #175): the platform label of a product — icon + text with its
    placeholders already resolved (Catalog LabelRenderer, read from the product index).
    A chip in the family's own accent tokens (--sf-accent / --sf-accent-subtle / --sf-radius-input),
    drawn over the bottom start corner of a card photo or of the product gallery.
    place: card | gallery. Nothing renders without a label.
--}}
@props(['label' => null, 'place' => 'card'])
@if ($label)
    <span {{ $attributes->class(['sf-plabel', 'sf-plabel-'.$place]) }} data-product-label="{{ $label['id'] }}" title="{{ $label['text'] }}">
        @if ($label['icon'])<x-ui::icon :name="$label['icon']" :size="$place === 'gallery' ? 16 : 12" class="shrink-0" />@endif
        <span class="sf-plabel-text" dir="auto">{{ $label['text'] }}</span>
    </span>
@endif
