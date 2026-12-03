{{--
    Elora hero banners (merged BannerCatalog 'home.hero'). style="contained" (v1 1:15432:
    1200-wide rounded slide, round prev / next buttons outside) or "full" (v2–v6: full-width
    543 tall slide with the banner title / subtitle / CTA over it, pill dots under it). split (Velvet 1:28994 / m 1:25995): every slide is the accent panel (badge,
    title, subtitle, button) beside the photo; fields a banner leaves empty use the store's texts.
    Swiper hero: autoplay + progress, no zoom or parallax on the photo, swipe / drag, keys, RTL; hidden when empty.
--}}
@props(['banners' => [], 'style' => 'full', 'accent' => false, 'split' => false])
@if ($banners !== [])
    @php($many = count($banners) > 1)
    <section @class(['elo-hero relative', 'elo-hero-contained' => $style === 'contained', 'elo-hero-full' => $style === 'full']) aria-roledescription="carousel" aria-label="{{ __st('catalog.home.hero_label') }}">
        <div class="swiper mo-hero elo-hero-swiper" @if ($many) data-hero='{"delay":6000}' @endif>
            <div class="swiper-wrapper">
                @foreach ($banners as $index => $banner)
                    @php($href = $banner->url ?: ($split ? route('storefront.new-in') : null))
                    @php($tag = $href ? 'a' : 'div')
                    <div class="swiper-slide" role="group" aria-roledescription="slide" aria-label="{{ $index + 1 }} / {{ count($banners) }}">
                        <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="elo-hero-slide">
                            <picture class="block size-full">
                                @if ($banner->mobileImageUrl)<source media="(max-width: 767px)" srcset="{{ $banner->mobileImageUrl }}">@endif
                                <img src="{{ $banner->imageUrl }}" alt="{{ $banner->title && ($banner->alt === null || $banner->alt === $banner->title) ? '' : ($banner->alt ?? $banner->title ?? '') }}" width="{{ $banner->width ?? 1440 }}" height="{{ $banner->height ?? 543 }}" class="size-full object-fill" @if ($index === 0) fetchpriority="high" loading="eager" @else loading="lazy" @endif decoding="async">
                            </picture>
                            @if ($split)
                                <span class="elo-hero-copy">
                                    <span class="elo-hero-badge">{{ __st('elora.home.hero_badge') }}</span>
                                    <span class="elo-hero-title" dir="auto">{{ $banner->title ?: __st('elora.home.hero_title') }}</span>
                                    <span class="elo-hero-sub" dir="auto">{{ $banner->subtitle ?: __st('elora.home.hero_sub') }}</span>
                                    <span class="elo-hero-cta mo-press">{{ $banner->ctaLabel ?: __st('elora.home.shop_now') }}</span>
                                </span>
                            @elseif ($style === 'full' && ($banner->title || $banner->ctaLabel))
                                <span class="elo-hero-copy">
                                    @if ($banner->title)<span class="elo-hero-title">@if ($accent && str_contains(trim($banner->title), ' '))<span class="elo-hero-accent">{{ \Illuminate\Support\Str::before(trim($banner->title), ' ') }}</span> {{ \Illuminate\Support\Str::after(trim($banner->title), ' ') }}@else{{ $banner->title }}@endif</span>@endif
                                    @if ($banner->subtitle)<span class="elo-hero-sub">{{ $banner->subtitle }}</span>@endif
                                    @if ($banner->ctaLabel)<span class="elo-hero-cta mo-press">{{ $banner->ctaLabel }}</span>@endif
                                </span>
                            @elseif ($banner->title || $banner->ctaLabel)
                                <span class="sr-only">{{ $banner->title }} {{ $banner->subtitle }} {{ $banner->ctaLabel }}</span>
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
            @if ($style === 'contained')
                <button type="button" class="elo-round-btn absolute -start-3 top-1/2 z-10 -translate-y-1/2 max-lg:hidden" data-motion-prev aria-label="{{ __st('elora.home.previous') }}"><x-ui::icon name="chevron-left" :size="20" class="rtl:-scale-x-100" /></button>
                <button type="button" class="elo-round-btn absolute -end-3 top-1/2 z-10 -translate-y-1/2 max-lg:hidden" data-motion-next aria-label="{{ __st('elora.home.next') }}"><x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
            @endif
            <div class="elo-hero-dots">
                <div class="swiper-pagination !static !w-auto" data-motion-pagination></div>
                <button type="button" class="grid size-6 place-items-center rounded-full bg-black/50 text-white" data-motion-pause aria-label="{{ __st('catalog.home.pause') }}" data-label-play="{{ __st('catalog.home.play') }}" data-label-pause="{{ __st('catalog.home.pause') }}"><x-ui::icon name="minus" :size="12" class="rotate-90" /></button>
            </div>
        @endif
    </section>
@endif
