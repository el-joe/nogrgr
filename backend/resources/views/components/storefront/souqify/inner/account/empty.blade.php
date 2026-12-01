{{-- Souqify orders empty state (1:76132 / m 1:77298): Figma art, title, text, dark pill. --}}
@props(['title', 'text' => null, 'action' => null, 'href' => null])
<div {{ $attributes->class(['sqa-none']) }}>
    <span class="sqa-none-art" aria-hidden="true"></span>
    <h2>{{ $title }}</h2>
    @if ($text)<p>{{ $text }}</p>@endif
    @if ($action && $href)
        <a href="{{ $href }}" class="sqa-btn sqa-btn-ink sqa-btn-pill mo-press">{{ $action }}<span class="sqa-ico sqa-ico-chevron rtl:-scale-x-100" aria-hidden="true"></span></a>
    @endif
</div>
