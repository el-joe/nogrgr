{{--
    Banner art inside a standard banner box (decision #214, the same in all 13 themes). The
    parent is the box (class sf-bx sf-bx-{hero|side|promo|flash}: fixed height per device,
    css/storefront/sf-banners.css); this fills it absolutely:
      - phone (< 640) shows the phone image, tablet / desktop the desktop image (<picture>);
      - art in the box's standard shape is shown edge to edge (object-fit: cover — it IS the
        box), any other art (older uploads, boxes of another shape such as the Market split or
        the Velvet photo panel: fit="contain") whole over a blurred copy of itself (no crop).
    size: the BannerSize of the BOX (a side banner shown as a hero slide is checked against
    the hero shape). eager: the first hero slide (LCP). mirror: the theme draws the banner text
    over the inline-start side, so in Arabic the art is flipped and its free side (the left in
    the standard art) stays under the text.
--}}
@props(['banner', 'size' => 'hero', 'eager' => false, 'fit' => 'auto', 'alt' => null, 'mirror' => false])
@php
    /** @var \App\Modules\Storefront\DTOs\BannerData $banner */
    $box = $size instanceof \App\Shared\Media\BannerSize ? $size : \App\Shared\Media\BannerSize::from($size);
    $desktopUrl = $banner->imageUrl ?: $banner->mobileImageUrl;
    $phoneUrl = $banner->mobileImageUrl;
    /* fit: auto | contain (both devices) | contain-desktop (a box of another shape only from 640 up, e.g. the Market split). */
    $coverDesktop = $fit === 'auto' && $banner->imageUrl && $banner->fits('desktop', $box);
    $coverPhone = $fit !== 'contain' && $banner->fits('phone', $box);
    [$desktopWidth, $desktopHeight] = $banner->width && $banner->height ? [$banner->width, $banner->height] : $box->desktop();
    [$phoneWidth, $phoneHeight] = $banner->mobileWidth && $banner->mobileHeight ? [$banner->mobileWidth, $banner->mobileHeight] : $box->phone();
    $alt ??= $banner->alt ?? $banner->title ?? '';
@endphp
<span {{ $attributes->class(['sf-bm', 'sf-bm-mirror' => $mirror]) }} data-fit-desktop="{{ $coverDesktop ? 'cover' : 'contain' }}" data-fit-phone="{{ $coverPhone ? 'cover' : 'contain' }}">
    @if (! $coverDesktop || ! $coverPhone)
        <picture class="sf-bm-back" aria-hidden="true">
            @if ($phoneUrl)<source media="(max-width: 639px)" srcset="{{ $phoneUrl }}">@endif
            <img src="{{ $desktopUrl }}" alt="" width="{{ $desktopWidth }}" height="{{ $desktopHeight }}" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async">
        </picture>
    @endif
    <picture class="sf-bm-pic">
        @if ($phoneUrl)<source media="(max-width: 639px)" srcset="{{ $phoneUrl }}" width="{{ $phoneWidth }}" height="{{ $phoneHeight }}">@endif
        <img src="{{ $desktopUrl }}" alt="{{ $alt }}" width="{{ $desktopWidth }}" height="{{ $desktopHeight }}" class="sf-bm-img" @if ($eager) fetchpriority="high" loading="eager" @else loading="lazy" @endif decoding="async" draggable="false">
    </picture>
</span>
