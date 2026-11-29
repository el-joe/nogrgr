{{--
    Souqify "Recommended Products" (v1 1:73116 / m 1:78163, v2–v6 "grid"): a plain CSS grid, not
    rails — columns follow the Figma card width (394 + 24 gap on v1: as many as fit, 3 on a
    1440 screen; 244 on v2–v6), two on phones. The first page (HomeService::
    SOUQIFY_RECOMMENDED_PAGE) is server-rendered, the next pages load on scroll from home.tab
    (JSON {html, next_url}, themes/souqify/partials/listing-cards, catalog/auto-more.js); the
    "See more" link stays a real link for crawlers / no-JS. Hidden when empty.
--}}
@props(['cards' => [], 'next' => null])
@if ($cards !== [])
    @php($more = Route::has('storefront.new-in') ? route('storefront.new-in') : null)
    <section class="sq-section sq-recommended" aria-labelledby="sq-rec-title">
        <div class="sq-hwrap">
            <x-sf::souqify.heading id="sq-rec-title" :title="__st('souqify.home.recommended')" :more="$more" class="mb-6 max-lg:mb-4" />
            <ul class="sq-rec-grid" id="sq-rec-grid" role="list" data-reveal-stagger>
                @foreach ($cards as $card)
                    <li class="min-w-0" data-reveal="fade-up"><x-sf::souqify.product-card :card="$card" class="h-full" /></li>
                @endforeach
            </ul>
            @if ($next)
                <div class="sq-more">
                    <a href="{{ $next }}" class="sq-outline-btn mo-press" data-load-more data-auto data-target="#sq-rec-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next">
                        <span data-load-more-label>{{ __st('catalog.see_more') }}</span>
                    </a>
                </div>
            @endif
        </div>
    </section>
@endif
