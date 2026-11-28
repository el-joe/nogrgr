{{--
    Elora Bloom "Recommended For You" (Figma 1:26772 desktop: rows of 210-wide cards, 24px column
    and row gaps; phone m 1:24444: two columns, 15px / 12px gaps). A plain CSS grid inside the
    section container, so its edges line up with the title and "see all" (mirrored in RTL):
    6 columns on desktop, 4 at tablet, 3 on small tablets, 2 on phones. Not a slider. Cards keep
    their corner labels; hover only adds the shadow (no lift), so rows stay aligned.
--}}
@props(['rows' => []])
@php($cards = array_slice(array_merge(...($rows ?: [[]])), 0, 42))
@if ($cards !== [])
    <section class="elo-section bloom-rec" aria-labelledby="bloom-rec-title">
        <div class="elo-home-wrap">
            <x-sf::elora.heading id="bloom-rec-title" :title="__st('elora.home.recommended')" :more="Route::has('storefront.new-in') ? route('storefront.new-in') : null" class="mb-6 max-lg:mb-4" />
            <div class="bloom-rec-grid" data-reveal-stagger>
                @foreach ($cards as $card)
                    <x-sf::elora.product-card :card="$card" class="h-full" data-reveal="fade-up" />
                @endforeach
            </div>
        </div>
    </section>
@endif
