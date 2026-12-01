{{--
    Theme preview card (vendor Figma VCard/Theme preview 296:39634: default 296:39592,
    hover 296:39613). 4:5 viewport (overflow hidden) holding the full-width page
    screenshot at its natural height, top aligned. Hover / keyboard focus scrolls the
    screenshot top → bottom (distance = image height − viewport height, duration
    clamp(4 s, imgH / 300 s, 9 s) linear), leaving eases back in 600 ms
    (resources/js/panels/ui/theme-card.js). Reduced motion: static. On touch the viewport
    links to `preview-url` (new tab). Short screenshots are contained, never cropped.
    `active` shows the success pill (`active-label`) and marks the card current.

    <x-ui::theme-card :image="$url" :name="$theme->name" :description="…" :active="$isDefault"
        :preview-url="$previewUrl">
        <x-slot:chips>…</x-slot:chips>
        <x-slot:actions>…</x-slot:actions>
    </x-ui::theme-card>
--}}
@props(['image' => null, 'name', 'description' => null, 'alt' => null, 'active' => false, 'activeLabel' => null, 'previewUrl' => null])
@php
    $viewportTag = $previewUrl ? 'a' : 'div';
    $alt ??= __($previewUrl ? 'ui.theme_card.preview_open' : 'ui.theme_card.preview_of', ['name' => $name]);
@endphp
<article {{ $attributes->class(['ui-theme-card', 'is-active' => $active]) }} @if ($active) aria-current="true" @endif>
    <{{ $viewportTag }}
        class="ui-theme-card-viewport"
        data-theme-scroll
        @if ($previewUrl) href="{{ $previewUrl }}" target="_blank" rel="noopener" @else tabindex="0" @endif
        aria-label="{{ $alt }}"
    >
        @if ($image)
            <img src="{{ $image }}" alt="" loading="lazy" decoding="async" class="ui-theme-card-shot" data-theme-shot>
        @else
            <span class="grid h-full w-full place-items-center text-ink-muted"><x-ui::icon name="palette" :size="32" /></span>
        @endif
        @if ($active)
            <span class="ui-theme-card-active absolute start-4 top-4">{{ $activeLabel ?? __('ui.status.active') }}</span>
        @endif
    </{{ $viewportTag }}>
    <div class="ui-theme-card-body flex flex-1 flex-col gap-3 p-4">
        <h3 class="ui-theme-card-name truncate">{{ $name }}</h3>
        @if ($description)
            <p class="ui-theme-card-desc line-clamp-2">{{ $description }}</p>
        @endif
        @isset($chips)
            <div class="flex flex-wrap gap-1.5">{{ $chips }}</div>
        @endisset
        @isset($actions)
            <div class="ui-theme-card-actions mt-auto flex flex-wrap items-center gap-3">{{ $actions }}</div>
        @endisset
    </div>
</article>
