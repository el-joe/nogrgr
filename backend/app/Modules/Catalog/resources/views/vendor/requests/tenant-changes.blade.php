{{--
    Vendor › Requests › Store changes (nav vendor.requests.tenant-changes.index; hub style of
    Figma 12:15910 / 12:24211): the store's countries / categories change requests with the
    platform's review note. Asking happens where the setting lives (Settings › General for
    countries, Catalog › Categories for categories), so the header links there.
    Data: $tabs, $stats {total, pending, approved}, $statuses, $types, $dataUrl,
    $askCountriesUrl, $askCategoriesUrl.
--}}
@php
    $number = static fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
    $tableId = 'vendor-requests-tenant-changes';
@endphp
<x-vendor::layout :title="__('catalog::vendor_requests.changes.title')" page="vendor-requests">
    <div class="vnd-requests grid gap-6" data-requests-list data-count-one="{{ __('catalog::vendor_requests.list.count_one') }}" data-total="{{ $stats['total'] }}">
        <x-ui::page-header :title="__('catalog::vendor_requests.changes.title')" :subtitle="__('catalog::vendor_requests.changes.subtitle')">
            @if ($askCountriesUrl || $askCategoriesUrl)
                <x-slot:actions>
                    @if ($askCategoriesUrl)
                        <x-ui::button variant="secondary" icon="grid" :href="$askCategoriesUrl" class="vnd-req-btn">{{ __('catalog::vendor_requests.changes.ask_categories') }}</x-ui::button>
                    @endif
                    @if ($askCountriesUrl)
                        <x-ui::button icon="globe" :href="$askCountriesUrl" class="vnd-req-btn">{{ __('catalog::vendor_requests.changes.ask_countries') }}</x-ui::button>
                    @endif
                </x-slot:actions>
            @endif
        </x-ui::page-header>

        @include('catalog::vendor.requests._hub-tabs', ['active' => 'tenant-changes'])

        <x-vendor::stat-cards class="vnd-req-stats" :label="__('catalog::vendor_requests.stats.label')" :items="[
            ['key' => 'total', 'label' => __('catalog::vendor_requests.stats.total'), 'value' => $number($stats['total']), 'note' => __('catalog::vendor_requests.changes.total_hint'), 'art' => 'kpi-requests.gif', 'size' => 130],
            ['key' => 'pending', 'label' => __('catalog::vendor_requests.stats.open'), 'value' => $number($stats['pending']), 'note' => __('catalog::vendor_requests.stats.open_hint'), 'art' => 'kpi-outstanding.gif', 'size' => 72],
            ['key' => 'approved', 'label' => __('catalog::vendor_requests.changes.approved'), 'value' => $number($stats['approved']), 'note' => __('catalog::vendor_requests.changes.approved_hint'), 'art' => 'kpi-paid.gif', 'size' => 38],
        ]" />

        <x-ui::datatable
            :id="$tableId"
            class="vnd-req-table vnd-req-table-changes"
            :url="$dataUrl"
            :columns="[
                ['data' => 'change_cell', 'name' => 'type', 'title' => __('catalog::vendor_requests.changes.columns.change'), 'orderable' => false, 'className' => 'vnd-req-col-request'],
                ['data' => 'note_cell', 'name' => 'admin_note', 'title' => __('catalog::vendor_requests.columns.reply'), 'orderable' => false, 'className' => 'vnd-req-col-reply'],
                ['data' => 'status_cell', 'name' => 'status', 'title' => __('catalog::vendor_requests.columns.status'), 'orderable' => false, 'className' => 'vnd-req-col-status'],
                ['data' => 'date_cell', 'name' => 'created_at', 'title' => __('catalog::vendor_requests.changes.columns.submitted'), 'className' => 'vnd-req-col-date'],
            ]"
            :order="[[3, 'desc']]"
            :empty-title="__('catalog::vendor_requests.changes.empty_title')"
            :empty-description="__('catalog::vendor_requests.changes.empty_description')"
        >
            <x-slot:filters>
                <div class="vnd-queue-head flex flex-wrap items-start justify-between gap-4">
                    <div class="grid min-w-0 gap-2 leading-[1.5]">
                        <h2 class="text-xl font-semibold text-[var(--vnd-title)] sm:text-2xl">{{ __('catalog::vendor_requests.list.title') }}</h2>
                        <p class="text-sm text-[var(--vnd-text-sub)] sm:text-base" data-queue-count="{{ $tableId }}" data-count-text="{{ __('catalog::vendor_requests.list.count') }}" aria-live="polite">{{ str_replace(':count', $number($stats['total']), __('catalog::vendor_requests.list.count')) }}</p>
                    </div>
                    <x-ui::filters-bar :target="$tableId" :search="false" more-icon class="w-full sm:w-auto">
                        <x-slot:more>
                            <x-ui::select name="type" :label="__('catalog::vendor_requests.changes.filters.type')" :options="$types" :placeholder="__('catalog::vendor_requests.filters.all')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor_requests.changes.filters.type')" />
                            <x-ui::select name="status" :label="__('catalog::vendor_requests.filters.status')" :options="$statuses" :placeholder="__('catalog::vendor_requests.filters.all')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor_requests.filters.status')" />
                        </x-slot:more>
                    </x-ui::filters-bar>
                </div>
            </x-slot:filters>
            @if ($askCountriesUrl)
                <x-slot:empty>
                    <x-ui::button icon="globe" :href="$askCountriesUrl">{{ __('catalog::vendor_requests.changes.ask_countries') }}</x-ui::button>
                </x-slot:empty>
            @endif
        </x-ui::datatable>
    </div>
</x-vendor::layout>
