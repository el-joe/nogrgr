{{--
    Souqify "Featured Products" (v1 1:73040): indigo swoosh band, 3 × 2 card grid and a tall
    "N% · Best Deals · Shop now" panel at the end (N = best discount in the offers; the panel
    is left out when nothing is discounted). Phone: the panel becomes a banner
    above the band (m 1:78112) and the cards a two-row rail.
--}}
@props(['cards' => [], 'offers' => [], 'section' => []])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
        $best = max(array_map(static fn ($card): int => (int) ($card->discount ?? 0), array_merge($offers, $cards)) + [0 => 0]);
        $offersUrl = Route::has('storefront.offers') ? route('storefront.offers') : null;
        $grid = array_slice($cards, 0, 6);
    @endphp
    @if ($best > 0 && $offersUrl)
        <a href="{{ $offersUrl }}" class="sq-section sq-deal-strip lg:hidden" data-reveal="fade-up">
            <span class="grid justify-items-start"><span class="text-4xl font-bold leading-none text-[#0159ed]">{{ $best }}%</span><span class="my-1 h-px w-12 bg-white" aria-hidden="true"></span><span class="text-lg uppercase">{{ __st('souqify.featured.label') }}</span><span class="text-base text-[#ff570f]">{{ __st('souqify.featured.best_deals') }}</span></span>
            <span class="sq-deal-btn mo-press">{{ __st('souqify.home.shop_now') }}</span>
        </a>
    @endif
    <section class="sq-section sq-featured" aria-label="{{ $title }}">
        <div class="sq-hwrap sq-featured-wrap">
            <x-sf::souqify.heading :title="$title" :subtitle="$section['subtitle_text'] ?? null" :more="$more" tone="light" class="mb-6 max-lg:mb-3" />
            <div @class(['grid gap-6 max-lg:hidden', 'lg:grid-cols-[minmax(0,1fr)_minmax(0,138px)]' => $best > 0 && $offersUrl])>
                <div class="grid grid-cols-3 gap-x-4 gap-y-6" data-reveal-stagger>
                    @foreach ($grid as $card)<x-sf::souqify.product-card :card="$card" class="sq-pc-grid" data-reveal="fade-up" />@endforeach
                </div>
                @if ($best > 0 && $offersUrl)
                    <a href="{{ $offersUrl }}" class="sq-deal-panel" data-reveal="slide-start">
                        <span class="sq-deal-percent">{{ $best }}<br>%</span>
                        <span class="my-6 h-px w-12 bg-white/80" aria-hidden="true"></span>
                        <span class="text-center text-xl uppercase leading-tight text-white/80">{{ __st('souqify.featured.label') }}</span>
                        <span class="mt-1.5 text-base font-semibold">{{ __st('souqify.featured.best_deals') }}</span>
                        <span class="sq-deal-btn mt-6">{{ __st('souqify.home.shop_now') }}</span>
                    </a>
                @endif
            </div>
            <x-sf::souqify.rail :cards="$grid" :rows="count($grid) > 2 ? 2 : 1" :label="$title" class="lg:hidden" />
        </div>
    </section>
@endif
