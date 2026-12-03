{{--
    Elora v1 hero (1:15548 desktop 1204 × 387, m 1:21126 329 × 106 with the next slide
    peeking): Swiper slides (autoplay, swipe / drag, keys, RTL) with the two round arrows of
    the design. Standard hero box since decision #214: 1204 × 540 (phone 208 tall); 1440 × 540
    art is centred and cover-fitted (about 8 % trimmed at each side), other art shown whole.
    The pause button (WCAG 2.2.2) shows on keyboard focus / hover only.
--}}
@props(['banners' => []])
@if ($banners !== [])
    @php
        $many = count($banners) > 1;
        $options = ['delay' => 6000, 'effect' => 'slide', 'swiper' => ['slidesPerView' => 'auto', 'spaceBetween' => 12, 'breakpoints' => ['768' => ['spaceBetween' => 15], '1024' => ['spaceBetween' => 32]]]];
    @endphp
    <section {{ $attributes->class(['v1-hero']) }} aria-roledescription="carousel" aria-label="{{ __st('catalog.home.hero_label') }}">
        <div class="v1-hero-frame">
            <div class="swiper mo-hero v1-hero-swiper" @if ($many) data-hero="{{ json_encode($options) }}" @endif>
                <div class="swiper-wrapper">
                    @foreach ($banners as $index => $banner)
                        @php($tag = $banner->url ? 'a' : 'div')
                        <div class="swiper-slide v1-hero-slide" role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ count($banners) }}">
                            <{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif class="v1-hero-link sf-bx sf-bx-hero">
                                <x-sf::banner-media :banner="$banner" size="hero" :eager="$index === 0" :alt="$banner->title && ($banner->alt === null || $banner->alt === $banner->title) ? '' : ($banner->alt ?? $banner->title ?? '')" />
                                @if ($banner->title || $banner->ctaLabel)<span class="sr-only">{{ $banner->title }} {{ $banner->subtitle }} {{ $banner->ctaLabel }}</span>@endif
                            </{{ $tag }}>
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($many)
                <button type="button" class="v1-arrow v1-arrow-prev" data-motion-prev aria-label="{{ __st('elora.home.previous') }}"><span class="v1-ico v1-ico-arrow" aria-hidden="true"></span></button>
                <button type="button" class="v1-arrow v1-arrow-next" data-motion-next aria-label="{{ __st('elora.home.next') }}"><span class="v1-ico v1-ico-arrow" aria-hidden="true"></span></button>
                <button type="button" class="v1-pause" data-motion-pause aria-label="{{ __st('catalog.home.pause') }}" data-label-play="{{ __st('catalog.home.play') }}" data-label-pause="{{ __st('catalog.home.pause') }}"><x-ui::icon name="minus" :size="12" class="rotate-90" /></button>
            @endif
        </div>
    </section>
@endif
