{{--
    Souqify hero (merged BannerCatalog 'home.hero' + 'home.promo').
      deck    v1: from lg a static split, no slider, every slot its own banner. Big slot = first
              home.hero banner; side slots = home.side (max 2), then the further home.hero banners.
              Three 813 + 466 stacked (1:72836), two 813 + 466 full height (285:24066), one full
              width (285:23975), all 600 tall. Below lg: a swiper of every home.hero banner
              (m 1:77894, souqify/home.js starts it); tablet adds the home.side row below.
      fresh   v2 (Souqify Fresh 1:81587 / m 1:78203): the deck's static split, full bleed (100%
              wide, 623 tall; phone 220 under the search pill). One banner = the Figma frame, two
              = big + one full-height side (285:24066), three = big + two stacked sides (1:72836),
              in the Fresh copy style (first word in the accent, purple pill). Below lg a swiper of
              every home.hero banner.
      tech    v3 (Souqify Tech 1:82290 / m 1:78652): the same static split at full bleed (581 tall;
              phone 185), one / two / three banners as above; the photo under a 67% black scrim,
              the copy centred (first word in the accent, big accent pill). Below lg a swiper of
              every home.hero banner.
      home    v4 (Souqify Home 1:82798 / m 1:78997): one full-width banner per slide, desktop and
              phone (client): every home.hero banner, then the home.side banners, in one swiper
              (slide + swipe / mouse drag, autoplay, dots + pause; no split). 629 tall (phone 220
              under the overlapping search pill), each photo whole over a blurred copy of it,
              copy at the start (first word in the accent, big accent pill).
      split   v5 / v6: full-width banner, copy at the start — the title's first word in
              the variant accent, big pill "Shop Now".
      center  full-width dark banner, centred copy (page-builder option).
    Photos fill their box (object-fit: fill, whole banner, #146). Swiper hero: autoplay + progress
    bar, swipe / drag, keys, pause control, RTL (no Ken Burns / parallax); hidden when the store
    has no hero banners.
--}}
@props(['banners' => [], 'side' => [], 'style' => 'deck'])
@if ($banners !== [])
    @php
        $banners = array_values($banners);
        /* Home (v4): the side banners are further slides of the one full-width swiper. */
        if ($style === 'home') {
            $banners = [...$banners, ...array_values($side)];
        }
        $many = count($banners) > 1;
        /* Market (deck), Fresh and Tech share the static split from lg and the phone swiper. */
        $deck = in_array($style, ['deck', 'fresh', 'tech'], true);
        /* Tech / Home: the free space around a contained photo is a soft blur of it (QA-SQT-001). */
        $backdrop = in_array($style, ['tech', 'home'], true);
        $side = $deck ? array_slice(array_values($side), 0, 2) : [];
        /* Desktop only: hero banners 2 and 3 take the side slots home.side leaves free. */
        $fill = $deck ? array_slice($banners, 1, 2 - count($side)) : [];
        $tiles = [...$side, ...$fill];
        /* v1: sliding hero (swipe); other styles cross-fade. Banners always show whole. */
        $config = match (true) {
            $deck => ['delay' => 6000, 'effect' => 'slide', 'swiper' => ['slidesPerView' => 1, 'spaceBetween' => 16, 'loop' => false, 'rewind' => true]],
            $style === 'home' => ['delay' => 6000, 'effect' => 'slide', 'swiper' => ['slidesPerView' => 1, 'spaceBetween' => 0, 'loop' => false, 'rewind' => true]],
            default => ['delay' => 6000],
        };
    @endphp
    <section @class(['sq-hero', 'sq-hero-'.$style]) @if (! $deck) aria-roledescription="carousel" @endif aria-label="{{ __st('catalog.home.hero_label') }}">
        <div @class(['sq-hwrap sq-hgrid' => $deck, 'sq-hgrid-side' => $tiles !== []])>
            <div class="sq-hero-main relative min-w-0" data-reveal="fade">
                <div class="swiper mo-hero sq-hero-swiper" @if ($many) {{ $deck ? 'data-sq-hero' : 'data-hero' }}='@json($config)' @endif>
                    <div class="swiper-wrapper">
                        @foreach ($banners as $index => $banner)
                            @php
                                $tag = $banner->url ? 'a' : 'div';
                                $words = $banner->title ? preg_split('/\s+/u', trim($banner->title), 2) : [];
                                /* v1: a short subtitle is the "Limited Edition" pill above the title, a long one the paragraph under it. */
                                $chip = $style === 'deck' && $banner->subtitle && mb_strlen($banner->subtitle) <= 32;
                            @endphp
                            <div class="swiper-slide" @if (! $deck) role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ count($banners) }}" @endif>
                                <{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif class="sq-hero-slide">
                                    @if ($backdrop)
                                        <picture aria-hidden="true">
                                            @if ($banner->mobileImageUrl)<source media="(max-width: 767px)" srcset="{{ $banner->mobileImageUrl }}">@endif
                                            <img src="{{ $banner->imageUrl }}" alt="" width="1440" height="{{ $style === 'home' ? 629 : 581 }}" class="sq-banner-backdrop" loading="lazy" decoding="async">
                                        </picture>
                                    @endif
                                    <picture class="block size-full">
                                        @if ($banner->mobileImageUrl)<source media="(max-width: 767px)" srcset="{{ $banner->mobileImageUrl }}">@endif
                                        <img src="{{ $banner->imageUrl }}" alt="{{ $banner->alt ?? $banner->title ?? '' }}" width="{{ $banner->width ?? ($style === 'deck' ? 813 : 1440) }}" height="{{ $banner->height ?? (['fresh' => 623, 'tech' => 581, 'home' => 629][$style] ?? 600) }}" class="sq-fill" @if ($index === 0) fetchpriority="high" loading="eager" @else loading="lazy" @endif decoding="async">
                                    </picture>
                                    @if ($banner->title || $banner->ctaLabel)
                                        <span class="sq-hero-copy">
                                            @if ($chip)<span class="sq-hero-chip">{{ $banner->subtitle }}</span>@endif
                                            @if ($words !== [])
                                                <span class="sq-hero-title"><span @class(['sq-hero-word' => $style !== 'deck'])>{{ $words[0] }}</span>{{ isset($words[1]) ? ' '.$words[1] : '' }}</span>
                                            @endif
                                            @if (! $chip && $banner->subtitle)<span class="sq-hero-sub">{{ $banner->subtitle }}</span>@endif
                                            @if ($banner->ctaLabel)<span class="sq-hero-cta mo-press">{{ $banner->ctaLabel }}</span>@endif
                                        </span>
                                    @endif
                                </{{ $tag }}>
                            </div>
                        @endforeach
                    </div>
                    @if ($many)
                        <span class="absolute inset-x-0 bottom-0 z-10 h-0.5 origin-left bg-white/80 rtl:origin-right" data-hero-progress></span>
                    @endif
                </div>
                @if ($many)
                    <div class="sq-hero-dots">
                        <div class="swiper-pagination !static !w-auto" data-motion-pagination></div>
                        <button type="button" class="grid size-6 place-items-center rounded-full bg-black/30 text-white" data-motion-pause aria-label="{{ __st('catalog.home.pause') }}" data-label-play="{{ __st('catalog.home.play') }}" data-label-pause="{{ __st('catalog.home.pause') }}"><x-ui::icon name="minus" :size="12" class="rotate-90" /></button>
                    </div>
                @endif
            </div>
            @if ($tiles !== [])
                <div @class(['sq-hside', 'sq-hside-'.count($tiles), 'sq-hside-row' => count($side) === 2, 'max-lg:hidden' => $side === []]) data-reveal-stagger>
                    @foreach ($tiles as $index => $banner)
                        <x-sf::souqify.banner :banner="$banner" size="side" :tall="count($tiles) === 1" :backdrop="$backdrop" data-reveal="slide-start" @class(['max-lg:hidden' => $index >= count($side)]) />
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
