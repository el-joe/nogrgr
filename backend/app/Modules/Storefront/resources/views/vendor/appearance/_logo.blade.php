{{-- Appearance › Logo (Figma 85:106903 "Current logo"): the store logo — an image (upload or the AI logo generator, VEN-034a, ai::vendor.ai-logo.card) or a text logo (x-vendor::logo-builder). --}}
@php
    $storeName = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $currentView = app(\App\Modules\Platform\Services\StoreSettingsService::class)->logoView($storeName);
@endphp
<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    @include('ai::vendor.ai-logo.card')
    <x-ui::card :title="__('content::store_appearance.logo.title')" :subtitle="__('content::store_appearance.logo.help')">
        @if ($currentView->isText())
            <div class="ui-checker flex h-40 w-full items-center justify-center overflow-hidden rounded-control border border-line p-4" data-logo-box>
                <span class="ui-logo-text max-w-full truncate" dir="{{ \App\Shared\Support\Locale::direction() }}" data-logo-current data-logo-style="{{ json_encode(['font' => $currentView->font?->stack(), 'weight' => $currentView->font?->weight(), 'color' => $logoStyle->color, 'background' => $logoStyle->background, 'radius' => $logoStyle->shape->radius()]) }}">{{ $currentView->text }}</span>
            </div>
        @elseif ($logoUrl)
            {{-- Fixed-height, clipped box: any logo (square, wide, tall) is contained and centred; the checkerboard shows transparent areas in light and dark. --}}
            <div class="ui-checker flex h-40 w-full items-center justify-center overflow-hidden rounded-control border border-line p-4" data-logo-box>
                <img src="{{ $logoUrl }}" alt="{{ __('content::store_appearance.logo.file') }}" class="block h-full max-h-full w-full max-w-full object-contain" data-logo-preview>
            </div>
        @else
            <x-ui::empty-state compact icon="image" :title="__('content::store_appearance.logo.empty')" />
        @endif
    </x-ui::card>
    @if ($canManage)
        <x-ui::card :title="__('content::store_appearance.logo.upload')">
            <form method="POST" action="{{ vendor_route('store.appearance.logo') }}" enctype="multipart/form-data" data-ajax data-appearance-form="logo" novalidate class="grid gap-5">
                @csrf
                <x-vendor::logo-builder id="appearance-logo" :style="$logoStyle" :locales="$locales" :store-name="$storeName">
                    <x-ui::image-upload name="logo[]" :label="__('content::store_appearance.logo.file')" :max="1" :main="false" :images="$logoUrl ? [['id' => 'current', 'url' => $logoUrl, 'alt' => __('content::store_appearance.logo.file')]] : []" accept="image/png,image/jpeg,image/webp,image/avif,image/svg+xml" :helper="__('content::store_appearance.logo.upload_help')" :required="! $logoUrl" />
                </x-vendor::logo-builder>
                <div class="flex justify-end">
                    <x-ui::button type="submit" icon="check">{{ __('content::store_appearance.save') }}</x-ui::button>
                </div>
            </form>
        </x-ui::card>
    @endif
</div>
