{{-- "Last Order" (Figma 12:15910): SUN, 15 Nov, 2026 — last conversation activity, else the last update. --}}
@php
    $date = $request->getAttribute('last_message_at') ?? $request->getAttribute('updated_at');
@endphp
@if ($date)
    <time datetime="{{ $date->toIso8601String() }}" title="{{ $date->locale(app()->getLocale())->translatedFormat('j M Y, H:i') }}" class="whitespace-nowrap">{{ mb_strtoupper($date->locale(app()->getLocale())->translatedFormat('D')) }}, {{ $date->locale(app()->getLocale())->translatedFormat('d M, Y') }}</time>
@else
    <span>—</span>
@endif
