{{--
    Product card (vendor Figma VCard/Product 296:39553 desktop / 296:39579 mobile row).
    Media is a 1:1 square; the image is w-full h-full object-contain on the subtle box,
    never cropped. Corner chips: `badge` (top-start pill, tone purple|brand|neutral|danger)
    and `chip-label` + `chip-value` (bottom-start dark glass over the image, value in brand
    orange — client card 12:12986).
    Body: name (Bold 24), summary (14 muted), the dark price box (`price-*`) and the light
    box (`side-*`), the `meta` slot, then the `actions` slot pinned to the bottom. The
    `media` slot adds overlays on the image (e.g. the "Cheaper than market" pill).
    layout="row" renders the 343 mobile row (120 px media, name / price / hint / actions).

    <x-ui::product-card :image="$url" :name="$name" :summary="$summary"
        :price-label="__('…')" :price="$money->format()" :price-hint="__('…')"
        :side-label="__('…')" :side-value="'24%'" :side-hint="__('…')" :badge="__('…')">
        <x-slot:actions>…</x-slot:actions>
    </x-ui::product-card>
--}}
@props([
    'image' => null,
    'name',
    'alt' => null,
    'summary' => null,
    'href' => null,
    'layout' => 'card',
    'badge' => null,
    'badgeTone' => 'purple',
    'chipLabel' => null,
    'chipValue' => null,
    'priceLabel' => null,
    'price' => null,
    'priceHint' => null,
    'sideLabel' => null,
    'sideValue' => null,
    'sideHint' => null,
    'sideTone' => null,
])
@php
    $row = $layout === 'row';
@endphp
<article {{ $attributes->class(['ui-product-card', 'ui-product-card-row' => $row]) }} data-layout="{{ $row ? 'row' : 'card' }}">
    <div class="ui-product-card-media relative aspect-square shrink-0 overflow-hidden">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $alt ?? $name }}" loading="lazy" decoding="async" class="ui-product-card-img h-full w-full object-contain">
        @else
            <span class="grid h-full w-full place-items-center text-ink-muted"><x-ui::icon name="image" :size="$row ? 28 : 40" /></span>
        @endif
        @if (! $row && ($badge || isset($badges)))
            <div class="ui-product-card-badges absolute start-4 top-4 flex flex-wrap gap-2">
                @if ($badge)
                    <span class="ui-product-chip" data-tone="{{ $badgeTone }}">{{ $badge }}</span>
                @endif
                {{ $badges ?? '' }}
            </div>
        @endif
        @if (! $row && $chipLabel)
            <span class="ui-product-glass absolute bottom-4 start-4">
                <span class="block text-xs font-medium">{{ $chipLabel }}</span>
                @if ($chipValue !== null)
                    <strong class="block text-base font-semibold text-primary" dir="ltr">{{ $chipValue }}</strong>
                @endif
            </span>
        @endif
        {{ $media ?? '' }}
    </div>
    <div class="ui-product-card-body flex min-w-0 flex-1 flex-col">
        <div class="grid gap-1">
            @if ($row && $badge)
                <span class="ui-product-chip justify-self-start" data-tone="{{ $badgeTone }}">{{ $badge }}</span>
            @endif
            <h2 class="ui-product-card-name">
                @if ($href)
                    <a href="{{ $href }}" class="hover:text-primary focus-visible:text-primary">{{ $name }}</a>
                @else
                    {{ $name }}
                @endif
            </h2>
            @if ($summary && ! $row)
                <p class="ui-product-card-summary">{{ $summary }}</p>
            @endif
        </div>
        @if ($row)
            @if ($price !== null)
                <p class="text-sm font-semibold text-primary"><span dir="ltr">{{ $price }}</span> @if ($priceHint)<span class="sr-only">{{ $priceHint }}</span>@endif</p>
            @endif
            @if ($sideValue !== null)
                <p class="text-xs text-[var(--vnd-text-sub,var(--color-ink-muted))]">{{ $sideLabel }} <span dir="ltr">{{ $sideValue }}</span></p>
            @endif
        @elseif ($price !== null || $sideValue !== null)
            <div class="grid grid-cols-2 gap-2">
                @if ($price !== null)
                    <div class="ui-product-price-dark">
                        @if ($priceLabel)<span class="text-xs">{{ $priceLabel }}</span>@endif
                        <strong class="text-2xl font-bold text-primary" dir="ltr">{{ $price }}</strong>
                        @if ($priceHint)<span class="text-xs">{{ $priceHint }}</span>@endif
                    </div>
                @endif
                @if ($sideValue !== null)
                    <div class="ui-product-price-light">
                        @if ($sideLabel)<span class="text-xs">{{ $sideLabel }}</span>@endif
                        <strong @class(['text-xl font-semibold', 'text-danger' => $sideTone === 'danger']) dir="ltr">{{ $sideValue }}</strong>
                        @if ($sideHint)<span class="text-xs">{{ $sideHint }}</span>@endif
                    </div>
                @endif
            </div>
        @endif
        {{ $meta ?? '' }}
        @isset($actions)
            <div class="ui-product-card-actions mt-auto grid gap-3">{{ $actions }}</div>
        @endisset
    </div>
</article>
