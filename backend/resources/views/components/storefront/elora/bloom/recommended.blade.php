{{--
    Elora Bloom "Recommended For You" (Figma 1:26772 desktop: rows of 210-wide cards, 24px column
    and row gaps; phone m 1:24444: two columns, 15px / 12px gaps). A plain CSS grid inside the
    section container, so its edges line up with the title and "see all" (mirrored in RTL):
    6 columns on desktop, 4 at tablet, 3 on small tablets, 2 on phones. Not a slider. The first
    page (HomeService::RECOMMENDED_PAGE cards) is server-rendered; the next pages load on scroll
    from home.tab (JSON {html, next_url}, see elora/home.js initAutoMore) and the "See more" link
    stays a real link for crawlers / no-JS. Cards keep their corner labels (`badges` false drops them: Noir / Coral); hover only adds the
    shadow (no lift), so rows stay aligned.
--}}
@props(['cards' => [], 'next' => null, 'delivery' => null, 'badges' => true])
    <section class="elo-section bloom-rec" aria-labelledby="bloom-rec-title">
        <div class="elo-home-wrap">
            <x-sf::elora.heading id="bloom-rec-title" :title="__st('elora.home.recommended')" :more="Route::has('storefront.recommended') ? route('storefront.recommended') : null" class="mb-6 max-lg:mb-4" />
            @if ($cards === [])
                <p class="py-10 text-center text-sm text-sf-muted" data-reveal="fade" role="status">{{ __st('catalog.recommended_empty') }}</p>
            @else
            <div class="bloom-rec-grid" id="bloom-rec-grid" data-reveal-stagger>
                @foreach ($cards as $card)
                    <div class="min-w-0" data-reveal="fade-up"><x-sf::elora.product-card :card="$card" :delivery="$delivery" :badges="$badges" /></div>
                @endforeach
            </div>
            @if ($next)
                <div class="elo-more">
                    <a href="{{ $next }}" class="elo-more-link mo-press" data-load-more data-auto data-target="#bloom-rec-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next">
                        <span data-load-more-label>{{ __st('catalog.see_more') }}</span>
                    </a>
                </div>
            @endif
            <x-sf::section.load-end :visible="! $next" />
            @endif
        </div>
    </section>
