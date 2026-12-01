{{--
    New Manufacturing Request (VEN-050e, Figma 12:16096 / mobile 12:24527): header with Back +
    Submit Request; the white r24 form card, two 542 columns: Product name* · Quantity*,
    Description* (248 high) · Link to Existing Product (search box + result list, the picked
    row white; requests.manufacturing.products), then Reference URL · Files (images / docs,
    max 5). Phones repeat a full-width Submit Request at the end of the card. Errors under each
    field (422), submit loading, success toast + open the new request.
--}}
@php
    $indexUrl = vendor_route('requests.manufacturing.index');
@endphp
<x-vendor::layout :title="__('catalog::vendor_requests.create.manufacturing_title')" page="vendor-requests">
    <div class="vnd-requests vnd-req-create grid gap-6" data-success-url="{{ $indexUrl }}">
        <x-ui::page-header :title="__('catalog::vendor_requests.create.manufacturing_title')" :subtitle="__('catalog::vendor_requests.create.manufacturing_subtitle')">
            <x-slot:actions>
                <x-ui::button variant="secondary" icon="arrow-right" :href="$indexUrl" class="vnd-req-btn vnd-req-back">{{ __('catalog::vendor_requests.create.back') }}</x-ui::button>
                <x-ui::button type="submit" form="vendor-request-form" class="vnd-req-btn">{{ __('catalog::vendor_requests.create.submit') }}</x-ui::button>
            </x-slot:actions>
        </x-ui::page-header>

        <x-ui::form id="vendor-request-form" :action="vendor_route('requests.manufacturing.store')" files class="vnd-req-form" data-reveal="fade-up">
            <div class="grid gap-6 lg:grid-cols-2">
                <x-ui::input name="subject" :label="__('catalog::vendor_requests.fields.subject_manufacturing')" :placeholder="__('catalog::vendor_requests.fields.subject_manufacturing_placeholder')" maxlength="255" required />
                <x-ui::input name="quantity" type="number" min="1" max="1000000" step="1" :label="__('catalog::vendor_requests.fields.quantity')" placeholder="0" required dir="ltr" inputmode="numeric" />
            </div>
            <div class="grid gap-6 lg:grid-cols-2">
                <x-ui::textarea name="notes" class="vnd-req-description" :label="__('catalog::vendor_requests.fields.description')" :placeholder="__('catalog::vendor_requests.fields.description_placeholder')" maxlength="5000" rows="9" required />
                @include('catalog::vendor.requests._product-picker')
            </div>
            <div class="grid gap-6 lg:grid-cols-2">
                <x-ui::input name="url" type="url" icon="link" :label="__('catalog::vendor_requests.fields.reference_url')" placeholder="https://" maxlength="2000" dir="ltr" :helper="__('catalog::vendor_requests.fields.reference_url_hint')" />
                <x-ui::file-upload name="files" multiple :label="__('catalog::vendor_requests.fields.images')" :hint="__('catalog::vendor_requests.fields.files_hint')" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip" />
            </div>
            <x-ui::button type="submit" class="vnd-req-submit-mobile w-full sm:hidden">{{ __('catalog::vendor_requests.create.submit') }}</x-ui::button>
        </x-ui::form>
    </div>
</x-vendor::layout>
