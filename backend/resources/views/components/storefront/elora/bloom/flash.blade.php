{{--
    Elora Bloom flash sale (Figma "Elora Variants" 1:26697, phone m 1:24306): purple panel —
    "Flash Sale" (100px), "up to N%" in yellow, white countdown pill with the alarm clock, ghost
    "Explore all"; the deals in the tilted card fan (Group 35: side cards scaled 0.835 and leaning
    -7° / +9°). Phones stack it centred with "Explore all" under the fan. The fan is the shared
    spotlight slider (core/motion/spotlight.js: drag, swipe, wheel, keys, RTL, reduced motion).
    Hidden without a live sale or without sellable deal products.
--}}
@props(['sale' => null, 'deals' => []])
@if ($sale && $deals !== [])
    @php
        $more = route('storefront.offers', ['flash' => 1]);
        $upTo = max(array_map(static fn ($card) => (int) ($card->discount ?? 0), $deals) + [0 => (int) $sale->percentage]);
        $loop = count($deals) >= 10;
    @endphp
    <section class="elo-flash-panel bloom-flash" aria-labelledby="bloom-flash-title">
        <div class="bloom-flash-inner">
            <div class="bloom-flash-copy" data-reveal="slide-start">
                <h2 id="bloom-flash-title" class="bloom-flash-title">
                    <span>{{ __st('elora.flash.title') }}</span>
                    @if ($upTo > 0)<span class="bloom-flash-upto">{{ __st('elora.flash.up_to', ['percent' => $upTo]) }}</span>@endif
                </h2>
                <div class="bloom-flash-timer">
                    <span class="bloom-flash-clock" aria-hidden="true"></span>
                    <x-sf::elora.countdown :ends-at="$sale->endsAt" class="elo-countdown-plain" />
                </div>
                <a href="{{ $more }}" class="bloom-flash-more bloom-flash-more-desk mo-press">{{ __st('elora.home.explore_all') }}</a>
            </div>
            <div class="bloom-flash-fan" data-reveal="fade-up">
                <div class="swiper mo-spotlight elo-spotlight" data-spotlight='{"layout":"center","loop":{{ $loop ? 'true' : 'false' }},"minScale":0.6,"step":0.165,"overlap":0.44,"tilt":8,"fade":0.6}' aria-roledescription="carousel" aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($deals as $card)
                            <div class="swiper-slide !h-auto">
                                <x-sf::elora.product-card :card="$card" class="elo-card-spot" />
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <a href="{{ $more }}" class="bloom-flash-more bloom-flash-more-phone mo-press">{{ __st('elora.home.explore_all') }}</a>
        </div>
    </section>
@endif
