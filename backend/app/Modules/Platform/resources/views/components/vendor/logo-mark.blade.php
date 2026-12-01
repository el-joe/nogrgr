{{--
    Store text logo as a small mark (store card / top bar avatar): the first letters of the
    wordmark in the logo's font, colour and background (painted by logo-builder.js).
    <x-vendor::logo-mark :logo="$storeLogoView" />
--}}
@props(['logo'])
@php
    /** @var \App\Modules\Platform\DTOs\Logo\StoreLogoView $logo */
    $style = $logo->style;
@endphp
<span class="ui-logo-text ui-logo-mark" dir="{{ \App\Shared\Support\Locale::direction() }}" title="{{ $logo->text }}" data-logo-current data-logo-style="{{ json_encode(['font' => $logo->font?->stack(), 'weight' => $logo->font?->weight(), 'color' => $style?->color, 'background' => $style?->background, 'radius' => '0']) }}">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($logo->text, 0, 2)) }}</span>
