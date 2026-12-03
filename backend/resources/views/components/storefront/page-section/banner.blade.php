{{--
    Store-page section "Banner" (VEN-032): the banners the store picked (live in the shopping
    country), contained (card width) or full (edge to edge); several = swipeable slider
    (Swiper "rail": touch, mouse drag, keys, RTL). Every slide is the standard hero box
    (decision #214: 540 tall, phone 208); art of another shape shows whole over a blurred copy.
--}}
@props(['section'])
@php $full = $section['style'] === 'full'; @endphp
<section @class(['relative', '-mx-4 md:-mx-[120px]' => $full]) aria-label="{{ $section['title'] ?? __st('pages.sections.banner') }}" data-reveal="fade-up">
    <div class="swiper" data-rail='{"spaceBetween":16,"slidesPerView":1}'>
        <div class="swiper-wrapper">
            @foreach ($section['banners'] as $index => $banner)
                <div class="swiper-slide">
                    @php $tag = $banner->url ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif @class(['sf-bx sf-bx-hero bg-sf-bg', 'rounded-sf-card' => ! $full])>
                        <x-sf::banner-media :banner="$banner" size="hero" :eager="$index === 0" />
                        @if ($banner->title || $banner->ctaLabel)
                            <span class="absolute inset-x-0 bottom-0 z-[1] flex flex-wrap items-end justify-between gap-3 bg-gradient-to-t from-black/60 to-transparent p-4 text-white md:p-8">
                                <span class="grid gap-1">
                                    @if ($banner->title)<span class="text-lg font-semibold md:text-2xl">{{ $banner->title }}</span>@endif
                                    @if ($banner->subtitle)<span class="text-sm opacity-90">{{ $banner->subtitle }}</span>@endif
                                </span>
                                @if ($banner->ctaLabel)<span class="rounded-sf-input bg-white px-4 py-2 text-sm font-medium text-sf-ink">{{ $banner->ctaLabel }}</span>@endif
                            </span>
                        @endif
                    </{{ $tag }}>
                </div>
            @endforeach
        </div>
    </div>
</section>
