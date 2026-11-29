{{--
    Cards of one Souqify "Recommended For You" page: the load-on-scroll fragment of home.tab,
    appended to the grid <ul id="sq-rec-grid">. Inputs: $cards.
--}}
@foreach ($cards as $card)
    <li class="min-w-0" data-reveal="fade-up"><x-sf::souqify.product-card :card="$card" class="h-full" /></li>
@endforeach
