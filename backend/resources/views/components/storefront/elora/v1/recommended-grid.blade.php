{{--
    Elora v1 "Recommended For You" (m 1:21350 grid, desktop cards of 1:20600): heading + product grid
    that closes the home page. The first page (HomeService::RECOMMENDED_PAGE cards) is server-rendered;
    the next pages load on scroll from home.tab (JSON {html, next_url}, elora/home.js initAutoMore),
    then a "that's all" line. 2 columns on phones, 3 / 4 on tablets, 5 on desktop (elora-v1.css).
--}}
@props(['cards' => [], 'title' => null, 'more' => null, 'delivery' => null, 'next' => null])
<section {{ $attributes->class(['v1-section v1-section-center v1-rec-end']) }} aria-label="{{ $title }}">
    <x-sf::elora.v1.heading :title="$title" icon="hand" style="center" :more="$more" />
    @if ($cards === [])
        <p class="py-10 text-center text-sm text-sf-muted" data-reveal="fade" role="status">{{ __st('catalog.recommended_empty') }}</p>
    @else
        <div class="v1-grid" id="v1-rec-grid" data-reveal-stagger>
            @foreach ($cards as $card)
                <x-sf::elora.v1.card :card="$card" size="grid" :delivery="$delivery" data-reveal="fade-up" />
            @endforeach
        </div>
        @if ($next)
            <div class="elo-more">
                <a href="{{ $next }}" class="elo-more-link mo-press" data-load-more data-auto data-target="#v1-rec-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next">
                    <span data-load-more-label>{{ __st('catalog.see_more') }}</span>
                </a>
            </div>
        @endif
        <x-sf::section.load-end :visible="! $next" />
    @endif
</section>
