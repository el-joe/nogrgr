{{--
    Elora Noir "Recommended For You" (Figma 1:27200, phone m 1:24837): the pointing-hand title
    row, then the same plain CSS grid as Bloom (6 / 4 / 3 / 2 columns, 24px gaps; phone 15 / 12)
    of the shared Elora card. First page server-rendered; next pages load on scroll from home.tab
    (elora/home.js initAutoMore), the "See more" link stays a real link. Not a slider.
--}}
@props(['cards' => [], 'next' => null, 'delivery' => null])
    <section class="noir-rec" aria-labelledby="noir-rec-title">
        <div class="elo-home-wrap">
            <div class="noir-rec-head" data-reveal="fade-up">
                <h2 id="noir-rec-title" class="noir-rec-title">
                    <span class="v1-ico v1-ico-hand" aria-hidden="true"></span>
                    <span>{{ __st('elora.home.recommended') }}</span>
                </h2>
                @if (Route::has('storefront.recommended'))<a href="{{ route('storefront.recommended') }}" class="elo-see-all">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            @if ($cards === [])
                <p class="py-10 text-center text-sm text-sf-muted" data-reveal="fade" role="status">{{ __st('catalog.recommended_empty') }}</p>
            @else
            <div class="noir-rec-grid" id="noir-rec-grid" data-reveal-stagger>
                @foreach ($cards as $card)
                    <div class="min-w-0" data-reveal="fade-up"><x-sf::elora.product-card :card="$card" :badges="false" :delivery="$delivery" /></div>
                @endforeach
            </div>
            @if ($next)
                <div class="elo-more">
                    <a href="{{ $next }}" class="elo-more-link mo-press" data-load-more data-auto data-target="#noir-rec-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next">
                        <span data-load-more-label>{{ __st('catalog.see_more') }}</span>
                    </a>
                </div>
            @endif
            <x-sf::section.load-end :visible="! $next" />
            @endif
        </div>
    </section>
