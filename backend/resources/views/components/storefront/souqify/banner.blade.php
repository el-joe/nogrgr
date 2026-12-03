{{--
    One Souqify promo / hero banner tile (BannerData): image (mobile source when set), dark
    gradient scrim, eyebrow · title · subtitle · CTA over it. size: side (v1 hero side cards) |
    promo (v1 "New Technology" pair). tall: the single full-height side slot (285:24066), the only
    side tile with a button.
    Standard boxes (decision #214): side 466 × 258 (the single tall slot 466 × 540 shows its art
    whole over a blurred copy), promo 670 × 300 / phone 358 × 199 (x-sf::banner-media). No zoom,
    parallax or hover scale on banner art (#146).
--}}
@props(['banner', 'size' => 'promo', 'index' => 0, 'tall' => false, 'backdrop' => false])
@php($tag = $banner->url ? 'a' : 'div')
<{{ $tag }} @if ($banner->url) href="{{ $banner->url }}" @endif {{ $attributes->class(['sq-banner', 'sq-banner-'.$size, 'sf-bx', 'sf-bx-'.($size === 'side' ? 'side' : 'promo')]) }}>
    <x-sf::banner-media :banner="$banner" :size="$size === 'side' ? 'side' : 'promo'" :fit="$tall ? 'contain' : 'auto'" mirror />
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
