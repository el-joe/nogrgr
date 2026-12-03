{{--
    Elora Velvet flash sale (Figma 1:29078, phone m 1:26071): accent band with the plus-lighter photo texture.
    Desktop: the "N% Off" pill + FLASH SALE artwork + "Ends in" countdown at the start, then a swipeable rail of
    columns of three wide cards (470 x 148) and the "Explore all" pill. Phone / tablet: artwork, countdown,
    then a swipeable rail of big product tiles (tilted backdrop, "Only $price" + "N% Off" pills) and the pill.
    Touch swipe + mouse drag + trackpad (Swiper rail); hidden without a live sale or deals.
--}}
@props(['sale' => null, 'deals' => [], 'delivery' => null])
@if ($sale && $deals !== [])
    @php
        $more = route('storefront.offers', ['flash' => 1]);
        $columns = array_chunk(array_values($deals), 3);
        $off = max(array_map(static fn ($card): int => (int) ($card->discount ?? 0), $deals));
        $logo = \Illuminate\Support\Facades\Vite::asset('resources/images/elora/bg-velvet/flash-logo.avif');
    @endphp
    <section class="vlv-flash" aria-labelledby="vlv-flash-title">
        <h2 id="vlv-flash-title" class="sr-only">{{ __st('elora.flash.title') }}</h2>
        <div class="vlv-flash-inner">
            <div class="vlv-flash-side" data-reveal="fade-up">
                @if ($off > 0)<span class="vlv-flash-off">{{ __st('elora.card.off', ['percent' => $off]) }}</span>@endif
                <span class="vlv-flash-logo"><img src="{{ $logo }}" alt="" width="316" height="316" loading="lazy" decoding="async"></span>
                <div class="vlv-flash-timer">
                    <span class="vlv-flash-ends">{{ __st('elora.flash.ends_in') }}</span>
                    <x-sf::elora.countdown :ends-at="$sale->endsAt" class="vlv-countdown" />
                </div>
            </div>
            <div class="vlv-flash-railwrap" data-reveal="fade-up">
                {{-- Desktop rail: columns of three wide cards. --}}
                <div class="swiper vlv-flash-rail vlv-flash-rail-wide" data-rail='{"spaceBetween":19.8}' aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($columns as $column)
                            <div class="swiper-slide vlv-flash-col">
                                @foreach ($column as $card)
                                    <x-sf::elora.noir.card :card="$card" size="vlv-flash" :delivery="$delivery" />
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
                {{-- Phone / tablet rail: one big product tile per slide. --}}
                <div class="swiper vlv-flash-rail vlv-flash-rail-narrow" data-rail='{"spaceBetween":16}' aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($deals as $card)
                            <article class="swiper-slide vlv-ftile mo-card" data-product="{{ $card->id }}">
                                <a href="{{ $card->url }}" class="vlv-ftile-photo" aria-label="{{ $card->name }}">
                                    <span class="vlv-ftile-back" aria-hidden="true"></span>
                                    <span class="vlv-ftile-front">
                                        @if ($card->image)
                                            <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="262" height="190" loading="lazy" decoding="async" class="vlv-ftile-img" data-fly-image>
                                        @endif
                                    </span>
                                </a>
                                <span class="vlv-ftile-price">{{ __st('elora.flash.only', ['price' => $card->price]) }}</span>
                                @if ($card->discount)<span class="vlv-ftile-off">{{ __st('elora.card.off', ['percent' => $card->discount]) }}</span>@endif
                            </article>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="vlv-flash-foot" data-reveal="fade-up">
                <a href="{{ $more }}" class="vlv-pill vlv-pill-accent mo-press">{{ __st('elora.home.explore_all') }}</a>
            </div>
        </div>
    </section>
@endif
