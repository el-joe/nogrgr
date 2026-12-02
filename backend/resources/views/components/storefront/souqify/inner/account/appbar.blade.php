{{--
    Phone app bar of an order page (m 1:80745, m 1:80856): round back button, title over a
    muted line, the slot at the end. It stands in for the family header below lg.
--}}
@props(['title', 'sub' => null, 'back'])
<div {{ $attributes->class(['sqa-appbar']) }}>
    <a href="{{ $back }}" class="sqa-round mo-press" aria-label="{{ __st('shell.back') }}"><x-ui::icon name="chevron-left" :size="20" class="rtl:-scale-x-100" /></a>
    <div class="min-w-0 flex-1">
        <p class="sqa-appbar-title"><bdi>{{ $title }}</bdi></p>
        @if ($sub)<p class="sqa-appbar-sub"><bdi>{{ $sub }}</bdi></p>@endif
    </div>
    {{ $slot }}
    <x-sf::top-actions />
    <x-sf::search-button />
</div>
