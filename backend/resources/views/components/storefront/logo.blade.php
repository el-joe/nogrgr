{{--
    Store logo: the tenant's own logo — its uploaded image (object-contain) or its text
    logo (font / colours / shape from the appearance stylesheet, .sf-logo-text, in the
    slot's own size) — otherwise its name as a wordmark (never the theme's demo brand).
    tone: dark (on light bars) | light (on dark/brand bars) | accent; applies to the
    name wordmark only (a text logo keeps the store's chosen colours).
    Name / text logos fit their slot (decision #208, .sf-logo-fit + core/logo-fit.js):
    smaller font first, then a second line, an ellipsis only as a last resort. A name link
    may shrink (an image logo keeps shrink-0), so the fit measures the room its bar leaves.
--}}
@props(['tone' => 'dark', 'size' => 'md'])
@php
    $logo = app(\App\Modules\Storefront\Services\Appearance\StorefrontAppearance::class)->logo();
    $name = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $home = Route::has('storefront.home') ? route('storefront.home') : null;
    $text = ['sm' => 'text-lg', 'md' => 'text-2xl', 'lg' => 'text-3xl'][$size] ?? 'text-2xl';
@endphp
<a @if ($home) href="{{ $home }}" @endif {{ $attributes->class(['inline-flex min-w-0 items-center', 'shrink-0' => $logo->isImage(), 'pointer-events-none' => ! $home]) }} aria-label="{{ $name }}">
    @if ($logo->isImage())
        <img src="{{ $logo->imageUrl }}" alt="{{ $name }}" class="h-8 w-auto max-w-[160px] object-contain" height="32">
    @elseif ($logo->isText())
        <span class="sf-logo-text sf-logo-fit leading-[1.2] {{ $text }}" data-logo-kind="text" data-logo-fit>{{ $logo->text }}</span>
    @else
        <span data-logo-fit @class(['sf-logo-fit font-semibold tracking-tight', $text, 'text-white' => $tone === 'light', 'text-sf-ink' => $tone === 'dark', 'text-sf-accent' => $tone === 'accent'])>{{ $name }}</span>
    @endif
</a>
