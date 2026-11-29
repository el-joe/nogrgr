{{--
    Cards of one Souqify listing page (grid children; also the load-on-scroll fragment).
    Inputs: $cards; optional $tag (best|new|rating|discount), $offset (rank of the first
    card), $deliveryBy, $eager.
--}}
@foreach ($cards as $index => $card)
    <div class="min-w-0" data-reveal="fade-up">
        @include('storefront::themes.souqify.partials.listing-card', ['card' => $card, 'tag' => $tag ?? null, 'rank' => ($offset ?? 0) + $index + 1, 'delivery' => $deliveryBy ?? null, 'eager' => ($eager ?? false) && $index < 3])
    </div>
@endforeach
