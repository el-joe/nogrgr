{{--
    "Link to Existing Product (optional)" (Figma 12:16108): search 48 #F5F5F5 r12 + result list
    #F0F0F0 r16 (rows 12/16 padding r12, the picked row white). Results come from
    requests.manufacturing.products (?q=, ?page=; {results: [{id, text}], pagination: {more}}),
    more load on scroll; loading / empty / error (retry) states. The pick is the hidden
    product_id; picking it again clears it. vendor/requests.js (bindProductPickers).
--}}
@php
    $pickerId = 'vendor-request-product';
@endphp
<x-ui::field :label="__('catalog::vendor_requests.fields.product')" :for="$pickerId.'-search'" error-key="product_id" class="vnd-req-picker" data-product-picker :data-url="vendor_route('requests.manufacturing.products')">
    <input type="hidden" name="product_id" value="" data-picker-value>
    <div class="vnd-req-picker-search flex h-12 items-center gap-2 rounded-[12px] px-4">
        <x-ui::icon name="search" :size="24" class="shrink-0" />
        <input id="{{ $pickerId }}-search" type="search" autocomplete="off" placeholder="{{ __('catalog::vendor_requests.fields.product_placeholder') }}" class="h-full w-full min-w-0 bg-transparent text-base outline-none" role="combobox" aria-expanded="true" aria-controls="{{ $pickerId }}-list" aria-autocomplete="list" data-picker-search>
    </div>
    <div class="vnd-req-picker-box relative rounded-[16px]" data-picker-box data-state="loading">
        <ul id="{{ $pickerId }}-list" role="listbox" aria-label="{{ __('catalog::vendor_requests.fields.product') }}" class="vnd-req-picker-list grid max-h-[171px] content-start gap-2 overflow-y-auto overscroll-contain py-3" data-picker-list></ul>
        <div class="grid gap-2 px-4 py-3" data-picker-skeleton aria-hidden="true">
            <span class="ui-skeleton h-4 w-11/12"></span>
            <span class="ui-skeleton h-4 w-9/12"></span>
            <span class="ui-skeleton h-4 w-10/12"></span>
        </div>
        <p class="px-4 py-6 text-center text-sm text-[var(--vnd-text-sub)]" data-picker-empty hidden>{{ __('catalog::vendor_requests.picker.empty') }}</p>
        <div class="grid justify-items-center gap-2 px-4 py-5 text-center text-sm text-[var(--vnd-text-sub)]" data-picker-error hidden>
            <span>{{ __('catalog::vendor_requests.picker.error') }}</span>
            <x-ui::button size="sm" variant="secondary" icon="refresh" data-picker-retry>{{ __('ui.retry') }}</x-ui::button>
        </div>
        <p class="sr-only" role="status" aria-live="polite" data-picker-status data-selected-text="{{ __('catalog::vendor_requests.picker.selected') }}" data-cleared-text="{{ __('catalog::vendor_requests.picker.cleared') }}"></p>
    </div>
</x-ui::field>
