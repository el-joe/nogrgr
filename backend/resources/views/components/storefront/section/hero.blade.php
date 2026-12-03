{{--
    Hero banner slider (Ecommet 1:1004; standard hero box since decision #214: 1440 × 540,
    phone 390 × 208 — x-sf::banner-media). Banners come from the
    merged BannerCatalog ('home.hero'); one banner = static, several = Swiper hero (fade,
    no zoom, autoplay with progress + pause, swipe / drag, RTL). Without banners it shows the
    old Ecommet fallback: a red brand band with the store name (pass `fallback`), else nothing.
--}}
@props(['banners' => [], 'class' => '', 'fallback' => null])
@php
    /* Every active banner with an image becomes one slide (a banner without any image has nothing to show). */
    $banners = array_values(array_filter($banners, static fn ($banner): bool => (bool) ($banner->imageUrl ?: $banner->mobileImageUrl)));
@endphp
@if ($banners === [] && $fallback)
    <section {{ $attributes->class(['eco-hero-fallback']) }} aria-label="{{ __st('catalog.home.hero_label') }}">
        <p class="eco-container text-center text-3xl font-bold tracking-wide text-white lg:text-5xl" data-reveal="fade-up">{{ $fallback }}</p>
    </section>
@elseif ($banners !== [])
    <section {{ $attributes->class(['relative w-full max-w-none overflow-hidden']) }} aria-roledescription="carousel" aria-label="{{ __st('catalog.home.hero_label') }}">
        <div class="swiper mo-hero" @if (count($banners) > 1) data-hero='{"delay":6000}' @endif>
            <div class="swiper-wrapper">
                @foreach ($banners as $index => $banner)
                    <div class="swiper-slide" role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ count($banners) }}">
                        @php($tag = $banner->url ? 'a' : 'div')
                        <{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif class="sf-bx sf-bx-hero w-full bg-eco-img">
                            <x-sf::banner-media :banner="$banner" size="hero" :eager="$index === 0" />
                            @if ($banner->title || $banner->ctaLabel)
                                <span class="sr-only">{{ $banner->title }} {{ $banner->subtitle }} {{ $banner->ctaLabel }}</span>
                            @endif
                        </{{ $tag }}>
                    </div>
                @endforeach
            </div>
            @if (count($banners) > 1)
                <div class="absolute inset-x-0 bottom-3 z-10 flex items-center justify-center gap-3">
                    <div class="swiper-pagination !static !w-auto" data-motion-pagination></div>
                    <button type="button" class="grid size-7 place-items-center rounded-full bg-black/40 text-white" data-motion-pause aria-label="{{ __st('catalog.home.pause') }}" data-label-play="{{ __st('catalog.home.play') }}" data-label-pause="{{ __st('catalog.home.pause') }}"><x-ui::icon name="minus" :size="14" class="rotate-90" /></button>
                </div>
                <span class="absolute inset-x-0 bottom-0 z-10 h-0.5 origin-left bg-white/80 rtl:origin-right" data-hero-progress></span>
            @endif
        </div>
    </section>
@endif
