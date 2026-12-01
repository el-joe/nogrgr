{{--
    One Souqify promo / hero banner tile (BannerData): image (mobile source when set), dark
    gradient scrim, eyebrow · title · subtitle · CTA over it. size: side (v1 hero side cards) |
    promo (v1 "New Technology" pair). tall: the single full-height side slot (285:24066), the only
    side tile with a button.
    The photo always shows whole (100% x 100%, fill): no zoom, parallax or hover scale on banner
    art (client, decision #146).
--}}
@props(['banner', 'size' => 'promo', 'index' => 0, 'tall' => false, 'backdrop' => false])
@php($tag = $banner->url ? 'a' : 'div')
<{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif {{ $attributes->class(['sq-banner', 'sq-banner-'.$size]) }}>
    @if ($tall || $backdrop)
        {{-- Fresh (v2) tall slot / every Tech (v3) hero tile: the free space around the contained photo is a soft blur of it. --}}
        <img src="{{ $banner->imageUrl }}" alt="" width="466" height="600" class="sq-banner-backdrop" loading="lazy" decoding="async" aria-hidden="true">
    @endif
    <picture class="absolute inset-0">
        {{-- Side tiles never show on phones: a blank pixel there saves the download. --}}
        @if ($size === 'side')
            <source media="(max-width: 767px)" srcset="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">
        @elseif ($banner->mobileImageUrl)
            <source media="(max-width: 767px)" srcset="{{ $banner->mobileImageUrl }}">
        @endif
        <img src="{{ $banner->imageUrl }}" alt="{{ $banner->alt ?? $banner->title ?? '' }}" width="{{ $size === 'side' ? 466 : 670 }}" height="{{ $size === 'side' ? ($tall ? 600 : 288) : 309 }}" class="sq-fill" loading="lazy" decoding="async">
    </picture>
    @if ($banner->title || $banner->ctaLabel)
        <span class="sq-banner-copy">
            @if ($size === 'promo' && $banner->subtitle)<span class="text-xl max-lg:text-sm">{{ $banner->subtitle }}</span>@endif
            @if ($banner->title)<span class="sq-banner-title">{{ $banner->title }}</span>@endif
            @if ($size === 'side' && $banner->subtitle)<span class="sq-banner-eyebrow">{{ $banner->subtitle }}</span>@endif
            @if ($size === 'promo' && $banner->ctaLabel)<span class="sq-banner-cta mo-press">{{ $banner->ctaLabel }}</span>@endif
            @if ($tall && $banner->ctaLabel)<span class="sq-banner-btn mo-press">{{ $banner->ctaLabel }}</span>@endif
        </span>
    @endif
</{{ $tag }}>
