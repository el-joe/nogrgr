{{--
    Admin › Localization › Country edit (ADM-096): names, phone code, default currency, main language,
    region, active, store setup quick pick + order (decision #203: only for an enabled country). ISO codes and the flag are reference data and stay as seeded.
--}}
@php
    /** @var \App\Modules\Localization\Models\Country $country */
    $title = __('localization::admin.countries.edit_title', ['name' => $country->name]);
    $activeState = (bool) old('is_active', $country->is_active);
    $quickState = (bool) old('is_quick_pick', $country->is_quick_pick);
    /** @var int $quickPickSlots positions 1..N (+1 for a new quick pick), unique and contiguous */
@endphp
<x-layouts.panel surface="admin" :title="$title">
    <x-ui::page-header
        :title="$title"
        :subtitle="__('localization::admin.countries.form_subtitle')"
        :breadcrumbs="[__('navigation.sections.system') => null, __('navigation.admin.localization') => null, __('localization::admin.countries.title') => route('admin.localization.countries.index'), $title => null]"
    />

    <form method="POST" action="{{ route('admin.localization.countries.update', $country) }}" data-ajax novalidate class="grid gap-6" x-data="{ active: {{ $activeState ? 'true' : 'false' }}, quick: {{ $quickState ? 'true' : 'false' }} }" x-effect="if (! active) quick = false">
        @csrf
        @method('PUT')

        <x-ui::card>
            <div class="mb-5 flex items-center gap-3">
                <span class="grid size-12 place-items-center rounded-full bg-subtle text-2xl" aria-hidden="true">{{ $country->flag }}</span>
                <span class="text-sm text-ink-secondary"><bdi dir="ltr">{{ $country->iso2 }} · {{ $country->iso3 }}@if ($country->numeric_code) · {{ $country->numeric_code }}@endif</bdi></span>
            </div>
            <div class="grid gap-5 md:grid-cols-2">
                <x-ui::input name="name[en]" :label="__('localization::admin.fields.name_en')" :value="$country->getTranslation('name', 'en', false)" required dir="ltr" maxlength="100" />
                <x-ui::input name="name[ar]" :label="__('localization::admin.fields.name_ar')" :value="$country->getTranslation('name', 'ar', false)" required dir="rtl" maxlength="100" />
                <x-ui::input name="phone_code" :label="__('localization::admin.countries.fields.phone_code')" :value="$country->phone_code" :helper="__('localization::admin.countries.phone_helper')" dir="ltr" maxlength="10" />
                <x-ui::select name="currency_code" :label="__('localization::admin.countries.fields.currency')" :options="$currencies" :selected="$country->currency_code" :placeholder="__('localization::admin.countries.no_currency')" allow-clear />
                <x-ui::select name="language_code" :label="__('localization::admin.countries.fields.language')" :options="$languages" :selected="$country->language_code" :placeholder="__('localization::admin.countries.no_language')" :helper="__('localization::admin.countries.language_helper')" allow-clear />
                <x-ui::select name="continent" :label="__('localization::admin.countries.fields.region')" :options="\App\Modules\Localization\Enums\Continent::options()" :selected="$country->continent?->value" :placeholder="__('localization::admin.countries.no_region')" :search="false" allow-clear />
            </div>
            <div class="mt-5 grid gap-5">
                <x-ui::switch name="is_active" :label="__('localization::admin.fields.active')" :description="__('localization::admin.countries.active_helper')" :checked="$country->is_active" x-model="active" />
                <div class="grid gap-2" data-country-quick-pick>
                    <x-ui::switch name="is_quick_pick" :label="__('localization::admin.countries.fields.quick_pick')" :description="__('localization::admin.countries.quick_pick_helper')" :checked="$quickState && $activeState" :disabled="! $activeState" x-model="quick" x-bind:disabled="! active" />
                    <p class="flex items-start gap-2 text-xs text-ink-secondary" x-show="! active" @if ($activeState) x-cloak @endif data-quick-pick-reason>
                        <x-ui::icon name="info" :size="14" class="mt-0.5 shrink-0" />{{ __('localization::admin.countries.quick_pick_needs_active') }}
                    </p>
                    @error('is_quick_pick')<p class="text-xs text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="max-w-xs" x-show="quick && active" @unless ($quickState && $activeState) x-cloak @endunless>
                    <x-ui::input type="number" name="quick_pick_order" :label="__('localization::admin.countries.fields.quick_pick_order')" :value="$country->quick_pick_order ?? $quickPickSlots" :helper="__('localization::admin.countries.quick_pick_order_helper', ['max' => $quickPickSlots])" min="1" max="{{ $quickPickSlots }}" step="1" inputmode="numeric" dir="ltr" x-bind:required="quick && active" />
                </div>
            </div>
        </x-ui::card>

        <div class="flex flex-wrap justify-end gap-3">
            <x-ui::button variant="secondary" :href="route('admin.localization.countries.index')">{{ __('ui.cancel') }}</x-ui::button>
            <x-ui::button type="submit" icon="check">{{ __('localization::admin.save') }}</x-ui::button>
        </div>
    </form>
</x-layouts.panel>
