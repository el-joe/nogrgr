{{--
    One theme card of the vendor themes page (VEN-030, Figma 85:104756, decision #119) on
    x-ui::theme-card (296:39634: full-width preview, hover / focus scrolls it top → bottom), name, description, chips (Default, "Active in: …",
    "Available in: …" when the theme is limited to some countries), actions (Activate as
    store default, "Use in countries" modal, Preview in a new tab).
    $use = ['default' => bool, 'countries' => [names]]; $allowedCountries = id => name.
--}}
@php
    $isDefault = $use['default'];
    $restricted = $theme->countries->isNotEmpty() && count($allowedCountries) < count($countries);
@endphp
<x-ui::theme-card
    :image="$theme->preview_url"
    :name="$theme->name"
    :description="$theme->description"
    :active="$isDefault"
    :active-label="__('content::vendor_themes.default_chip')"
    :alt="__('content::vendor_themes.preview_of', ['theme' => $theme->name])"
    :preview-url="vendor_route('store.themes.preview', ['theme' => $theme->id])"
    data-theme-id="{{ $theme->id }}"
>
    @if ($use['countries'] !== [] || $restricted)
        <x-slot:chips>
        @if ($use['countries'] !== [])
            <x-ui::badge tone="success" class="max-w-full" title="{{ implode(', ', $use['countries']) }}"><span class="truncate">{{ __('content::vendor_themes.active_in', ['countries' => implode(', ', $use['countries'])]) }}</span></x-ui::badge>
        @endif
        @if ($restricted)
            <x-ui::badge tone="info" variant="outline" class="max-w-full" title="{{ implode(', ', $allowedCountries) }}"><span class="truncate">{{ __('content::vendor_themes.available_in', ['countries' => implode(', ', $allowedCountries)]) }}</span></x-ui::badge>
        @endif
        </x-slot:chips>
    @endif
    <x-slot:actions>
        @if ($canManage && ! $isDefault)
            <form method="POST" action="{{ vendor_route('store.themes.activate') }}" data-ajax novalidate class="contents">
                @csrf
                <input type="hidden" name="theme" value="{{ $theme->id }}">
                <input type="hidden" name="default" value="1">
                <x-ui::button type="submit" size="lg">{{ __('content::vendor_themes.activate_default') }}</x-ui::button>
            </form>
        @endif
        @if ($canManage && $allowedCountries !== [])
            <x-ui::button size="lg" variant="secondary" data-remote-modal="vendor-theme-modal" :data-url="vendor_route('store.themes.countries', ['theme' => $theme->id])">{{ __('content::vendor_themes.use_in_countries') }}</x-ui::button>
        @endif
        <x-ui::icon-button variant="secondary" icon="eye" :href="vendor_route('store.themes.preview', ['theme' => $theme->id])" target="_blank" rel="noopener" class="size-12!" :label="__('content::vendor_themes.preview_of', ['theme' => $theme->name])" />
    </x-slot:actions>
</x-ui::theme-card>
