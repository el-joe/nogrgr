{{--
    Target Markets (Figma 12:14977): picked country chips (r38 #FFF1E6, × removes), search 48
    #F5F5F5 r12 and the #F0F0F0 r16 check list (checkbox + flag name) that filters as you
    type. Plain country_ids[] checkboxes, so it posts without JS. vendor/requests.js
    (bindMarketPickers). $label, $countries (id => flag + name).
--}}
@php
    $pickerId = 'vendor-request-markets';
@endphp
<x-ui::field :label="$label" :for="$pickerId.'-search'" error-key="country_ids" class="vnd-req-markets" data-market-picker>
    <div class="flex flex-wrap gap-2" data-market-chips aria-live="polite" data-remove-label="{{ __('catalog::vendor_requests.picker.remove') }}"></div>
    <div class="vnd-req-picker-search flex h-12 items-center gap-2 rounded-[12px] px-4">
        <x-ui::icon name="search" :size="24" class="shrink-0" />
        <input id="{{ $pickerId }}-search" type="search" autocomplete="off" placeholder="{{ __('catalog::vendor_requests.fields.countries_placeholder') }}" class="h-full w-full min-w-0 bg-transparent text-base outline-none" aria-controls="{{ $pickerId }}-list" data-market-search>
    </div>
    <div class="vnd-req-picker-box rounded-[16px]">
        <ul id="{{ $pickerId }}-list" class="vnd-req-market-list grid max-h-[171px] content-start overflow-y-auto overscroll-contain py-2" aria-label="{{ $label }}">
            @foreach ($countries as $id => $country)
                <li data-market-option data-name="{{ mb_strtolower($country) }}">
                    <label class="vnd-req-market-row flex cursor-pointer items-center gap-2 px-4 py-3">
                        <input type="checkbox" name="country_ids[]" value="{{ $id }}" class="ui-check" data-market-check data-label="{{ $country }}">
                        <span class="font-semibold">{{ $country }}</span>
                    </label>
                </li>
            @endforeach
        </ul>
        <p class="px-4 py-6 text-center text-sm text-[var(--vnd-text-sub)]" data-market-empty hidden>{{ __('catalog::vendor_requests.picker.no_countries') }}</p>
    </div>
</x-ui::field>
