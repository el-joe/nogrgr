{{--
    Souqify "Recommended Products" (v1 1:73116 / m 1:78163, v2–v6 "grid"): a plain CSS grid, not
    rails — columns follow the Figma card width (394 + 24 gap on v1: as many as fit, 3 on a
    1440 screen; 244 on v2–v6), two on phones. The first page (HomeService::
    SOUQIFY_RECOMMENDED_PAGE) is server-rendered, the next pages load on scroll from home.tab
    (JSON {html, next_url}, themes/souqify/partials/listing-cards, catalog/auto-more.js); the
    "See more" link stays a real link for crawlers / no-JS. Hidden when empty.
    Fresh (v2, 1:82242 / m 1:78569) "Recommended For You", as Elora Bloom: five 250 columns
    (24 / 19 gaps; phones two, 12 gaps), "see all" (phones "Explore all"), skeleton cards while a
    page loads, the retry link when a page fails, an end note after the last page and an empty state when there is nothing to
    recommend yet. Tech (v3, 1:82730 / m 1:78915) uses the same section: five 250 columns (24 / 19
    gaps), phones two columns of 165 (12 gaps). Home (v4, 1:83096 / m 1:79236) likewise: five 250
    columns (19 gaps, 24 between rows), phones two columns of 165 (12 gaps). Kids (v5, 1:83862 /
    m 1:79661) and Style (v6, 1:84270 / m 1:80017) likewise: five 250.6 columns (18.8 gaps), phones two
    columns of 165.3 (12 gaps).
--}}
@props(['cards' => [], 'next' => null])
@php
    /* Fresh (v2), Tech (v3), Home (v4), Kids (v5) and Style (v6) share the Bloom-style "Recommended For You" (states, skeleton). */
    $fresh = in_array(app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme()->variant, [2, 3, 4, 5, 6], true);
    $more = Route::has('storefront.recommended') ? route('storefront.recommended') : null;
@endphp
@if ($cards !== [] || ($fresh && $more))
    <section @class(['sq-section sq-recommended', 'sq-rec-fresh' => $fresh]) aria-labelledby="sq-rec-title" aria-busy="false" data-sq-rec>
        <div class="sq-hwrap">
            @if ($fresh)
                <div class="sq-heading mb-6 max-lg:mb-4" data-reveal="fade-up">
                    <h2 id="sq-rec-title" class="sq-heading-title">{{ __st('souqify.home.recommended_for_you') }}</h2>
                    @if ($more)
                        <a href="{{ $more }}" class="sq-see-all"><span class="max-lg:hidden">{{ __st('souqify.home.see_all') }}</span><span class="lg:hidden">{{ __st('souqify.home.explore_all') }}</span></a>
                    @endif
                </div>
            @else
                <x-sf::souqify.heading id="sq-rec-title" :title="__st('souqify.home.recommended')" :more="$more" class="mb-6 max-lg:mb-4" />
            @endif
            @if ($cards === [])
                <div class="sq-rec-empty" data-reveal="fade-up">
                    <x-ui::icon name="sparkles" :size="40" class="text-sf-accent" />
                    <p>{{ __st('souqify.home.recommended_empty') }}</p>
                    <a href="{{ $more }}" class="sq-outline-btn mo-press">{{ __st('souqify.home.explore_all') }}</a>
                </div>
            @else
                <ul class="sq-rec-grid" id="sq-rec-grid" role="list" data-reveal-stagger>
                    @foreach ($cards as $card)
                        <li class="min-w-0" data-reveal="fade-up"><x-sf::souqify.product-card :card="$card" class="h-full" /></li>
                    @endforeach
                </ul>
                @if ($next)
                    {{-- Shown while the next page loads (aria-busy on the section, souqify/home.js), on every Souqify variant. --}}
                    <ul class="sq-rec-grid sq-rec-skeleton" role="list" aria-hidden="true">
                        @foreach (range(1, $fresh ? 5 : 3) as $slot)
                            <li class="sq-rec-ghost"><span class="sq-rec-ghost-media"></span><span class="sq-rec-ghost-line"></span><span class="sq-rec-ghost-line sq-rec-ghost-short"></span></li>
                        @endforeach
                    </ul>
                    <div class="sq-more">
                        <a href="{{ $next }}" class="sq-outline-btn mo-press" data-load-more data-auto data-target="#sq-rec-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next">
                            <span data-load-more-label>{{ __st('catalog.see_more') }}</span>
                        </a>
                    </div>
                    {{-- End of the list: shown once the last page is in (souqify/home.js). --}}
                    <div class="sq-rec-end" hidden data-sq-rec-end>
                        <p>{{ __st('souqify.home.recommended_end') }}</p>
                        @if ($more)
                            <a href="{{ $more }}" class="sq-outline-btn mo-press">{{ __st('souqify.home.explore_all') }}</a>
                        @endif
                    </div>
                @else
                    {{-- Everything fit on the first page: the end note shows right away. --}}
                    <div class="sq-rec-end" data-sq-rec-end>
                        <p>{{ __st('souqify.home.recommended_end') }}</p>
                        @if ($more)
                            <a href="{{ $more }}" class="sq-outline-btn mo-press">{{ __st('souqify.home.explore_all') }}</a>
                        @endif
                    </div>
                @endif
            @endif
        </div>
    </section>
@endif
