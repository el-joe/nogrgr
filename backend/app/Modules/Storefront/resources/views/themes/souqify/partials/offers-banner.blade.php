{{-- One offers banner, shown whole at its own ratio (#149); $banner from OffersPageData, $eager for the first. --}}
@php($tag = $banner['url'] ? 'a' : 'div')
<{{ $tag }} @if ($banner['url']) href="{{ $banner['url'] }}" @endif class="sqo-banner">
    <picture>
        @if ($banner['mobile'])<source media="(max-width: 1023px)" srcset="{{ $banner['mobile'] }}">@endif
        <img src="{{ $banner['image'] }}" alt="{{ $banner['alt'] }}" @if ($banner['width'] && $banner['height']) width="{{ $banner['width'] }}" height="{{ $banner['height'] }}" @endif loading="{{ ($eager ?? false) ? 'eager' : 'lazy' }}" decoding="async" draggable="false">
    </picture>
</{{ $tag }}>
