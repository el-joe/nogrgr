{{-- Tenant storefront. family = ecommet|elora|souqify (theme registry decides); one stylesheet per variant (StorefrontAssets, decision #191). --}}
@props(['family' => 'ecommet', 'variant' => null, 'title' => null, 'fullTitle' => null])
<x-layouts.document
    surface="storefront"
    :title="$title"
    :full-title="$fullTitle"
    :entries="\App\Modules\Storefront\Support\StorefrontAssets::entries($family, $variant)"
    body-class="bg-surface text-ink"
    data-theme-family="{{ $family }}"
    :data-theme-variant="$variant"
    data-motion-root
>
    <x-slot:head>{{ $head ?? '' }}</x-slot:head>
    {{ $slot }}
</x-layouts.document>
