{{--
    Catalog page header (Figma 12:12968 "Frame 435"): welcome title + subtitle, then either
    the header search box ("Frame 18", 329 × 48 #E7E7E7 r8 — pass $search = datatable id;
    it drives that table's search like the filters bar) or the actions passed as $actions
    (HTML string).
--}}
@php
    $store = tenant();
@endphp
<header class="flex flex-wrap items-center justify-between gap-4" data-reveal="fade-up">
    <div class="grid min-w-0 gap-1">
        <h1 class="text-[26px] font-bold leading-[1.5] text-ink sm:text-[32px]">{{ $title ?? __('catalog::vendor.welcome', ['store' => $store?->getAttribute('name')]) }}</h1>
        <p class="text-sm text-ink-muted">{{ $subtitle ?? __('catalog::vendor.welcome_subtitle') }}</p>
    </div>
    @isset($search)
        <label class="vnd-header-search w-full sm:w-[329px]">
            <x-ui::icon name="search" :size="24" />
            <span class="sr-only">{{ $searchPlaceholder ?? __('ui.filters.search') }}</span>
            <input type="search" name="search" data-filter data-filter-debounce data-filter-for="{{ $search }}" data-filter-label="{{ __('ui.filters.search') }}" placeholder="{{ $searchPlaceholder ?? __('ui.filters.search') }}" autocomplete="off">
        </label>
    @endisset
    @isset($actions)
        <div class="flex w-full flex-wrap gap-3 sm:w-auto">{!! $actions !!}</div>
    @endisset
</header>
