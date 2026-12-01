{{-- Submitted on (SUN, 15 Nov, 2026), reviewed date underneath once decided. --}}
@php
    $locale = app()->getLocale();
    $format = static fn ($date): string => mb_strtoupper($date->locale($locale)->translatedFormat('D')).', '.$date->locale($locale)->translatedFormat('d M, Y');
@endphp
<span class="grid gap-0.5">
    @if ($request->created_at)
        <time datetime="{{ $request->created_at->toIso8601String() }}" class="whitespace-nowrap">{{ $format($request->created_at) }}</time>
    @endif
    @if ($request->reviewed_at)
        <span class="whitespace-nowrap text-xs">{{ __('catalog::vendor_requests.changes.reviewed_on', ['date' => $format($request->reviewed_at)]) }}</span>
    @endif
</span>
