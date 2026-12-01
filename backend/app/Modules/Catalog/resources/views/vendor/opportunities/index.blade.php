{{--
    Today's chances (VEN-015, Tenant Panel Layout 12:12050, mobile 12:18958): "Welcome back"
    header with the "Select your country" chip (294 × 54 #E2E2E2 r8: shows the chances whose
    best markets include that country), then central products ranked by margin as
    opportunity cards (2 × 566, gap 24 / rows 20; one column on phones) and the pager. "Add
    to store & create your Ad" opens the select markets modal (VEN-015a, 12:14756); added
    products offer flash sale / trending / Create your Ad and the markets view (VEN-015b,
    12:14923). Behaviour: panels/vendor/opportunities.js (+ vendor-catalog remote modals).
    Data: $categoryOptions, $countryOptions, $dataUrl.
--}}
<x-vendor::layout
    :title="__('catalog::vendor.opportunities.title')"
    :heading="__('catalog::vendor.welcome', ['store' => tenant()?->getAttribute('name')])"
    :subheading="__('catalog::vendor.opportunities.subtitle')"
    page="vendor-catalog"
>
    <div class="grid gap-6 *:min-w-0" data-page="vendor-opportunities" data-opportunities>
        <header class="flex flex-wrap items-center justify-between gap-4" data-reveal="fade-up">
            <div class="hidden min-w-0 gap-1 lg:grid">
                <h1 class="text-[32px] font-bold leading-[1.5] text-ink">{{ __('catalog::vendor.welcome', ['store' => tenant()?->getAttribute('name')]) }}</h1>
                <p class="text-sm text-ink-muted">{{ __('catalog::vendor.opportunities.subtitle') }}</p>
            </div>
            @if ($countryOptions !== [])
                <x-ui::select
                    name="market_country"
                    id="opportunities-country"
                    :label="__('catalog::vendor.opportunities.country_filter')"
                    label-hidden
                    :options="$countryOptions"
                    :placeholder="__('catalog::vendor.opportunities.country_placeholder')"
                    allow-clear
                    class="vnd-opp-country w-full sm:w-[294px]"
                    data-opportunities-country
                />
            @endif
        </header>

        <p class="rounded-[12px] bg-surface px-4 py-3 text-sm text-ink-muted" data-opportunities-none hidden>{{ __('catalog::vendor.opportunities.country_none') }}</p>

        <x-ui::datatable
            id="opportunities"
            class="vnd-card-grid vnd-opp-grid"
            :url="$dataUrl"
            :stack="false"
            :page-length="12"
            :per-page="[12, 24, 48]"
            :columns="[['data' => 'card', 'title' => __('catalog::vendor.opportunities.title'), 'orderable' => false, 'searchable' => false]]"
            :empty-title="__('catalog::vendor.opportunities.empty_title')"
            :empty-description="__('catalog::vendor.opportunities.empty_description')"
        />
    </div>

    <x-ui::modal id="markets-modal" :title="__('catalog::vendor.opportunities.markets_title')" :subtitle="__('catalog::vendor.opportunities.markets_subtitle')">
        @include('catalog::admin.partials.remote-states', ['error' => __('catalog::vendor.opportunities.load_error')])
    </x-ui::modal>
    @include('commerce::vendor.flash-sales._attach-modal')
    @include('ai::vendor.ad-studio.modal')
</x-vendor::layout>
