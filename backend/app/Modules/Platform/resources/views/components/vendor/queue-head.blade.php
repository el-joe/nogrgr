{{--
    Vendor list-table head (Figma "Order Queue" 12:15225 / "Customer List"): title SemiBold 24,
    live "N … matched" line (vendor/queue.js fills [data-queue-count] from datatable:drawn),
    search 313 × 48 #F5F5F5 r8 and the 56 × 48 brand filter button that opens the filters
    drawer (`more` slot). Put it in <x-ui::datatable>'s filters slot.
--}}
@props(['target', 'title', 'countText', 'initial' => null, 'searchPlaceholder' => null])
<div class="vnd-queue-head flex flex-wrap items-start justify-between gap-4">
    <div class="grid min-w-0 gap-2 leading-[1.5]">
        <h2 class="text-xl font-semibold text-[var(--vnd-title)] sm:text-2xl">{{ $title }}</h2>
        <p class="text-sm text-[var(--vnd-text-sub)] sm:text-base" data-queue-count="{{ $target }}" data-count-text="{{ $countText }}" aria-live="polite">@if ($initial !== null){{ str_replace(':count', \Illuminate\Support\Number::format($initial, locale: \App\Shared\Support\Locale::numberLocale()), $countText) }}@endif</p>
    </div>
    <x-ui::filters-bar :target="$target" :search-placeholder="$searchPlaceholder" more-icon class="w-full sm:w-auto">
        @isset($more)
            <x-slot:more>{{ $more }}</x-slot:more>
        @endisset
    </x-ui::filters-bar>
</div>
