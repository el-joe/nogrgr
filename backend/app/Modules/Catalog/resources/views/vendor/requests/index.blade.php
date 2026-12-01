{{--
    Vendor › Requests (VEN-050 hub, 050a product / 050d manufacturing / 050g brand lists,
    Figma 12:15910 / mobile 12:24211): header with "download report" (every kind, carries
    the active filters) + "Add Request" (product / brand modal VEN-050b / 050h, the
    manufacturing page VEN-050e), the hub pill tabs (unread counts; + Store changes),
    Total / Pending / Completed cards (swipe row on phones) and the "Your Requests" card:
    live "N requests found.", search + filter drawer (status), table Product · Qty · Admin
    Notes · Status · Last Order · Actions; request cards on phones (vendor/requests.css).
    Data: $kind, $tabs, $stats, $statuses, $canManage, $dataUrl, $exportUrl, $createUrl.
--}}
@php
    $key = $kind->value;
    $isManufacturing = $kind === \App\Modules\Catalog\Enums\RequestKind::Manufacturing;
    $number = static fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
    $tableId = 'vendor-requests-'.$key;
    $columns = [['data' => 'request', 'title' => __('catalog::vendor_requests.columns.request_'.$key), 'className' => 'vnd-req-col-request']];
    if ($isManufacturing) {
        $columns[] = ['data' => 'quantity', 'title' => __('catalog::vendor_requests.columns.quantity'), 'orderable' => false, 'className' => 'vnd-req-col-qty'];
    }
    $columns = [...$columns,
        ['data' => 'reply', 'title' => __('catalog::vendor_requests.columns.reply'), 'orderable' => false, 'className' => 'vnd-req-col-reply'],
        ['data' => 'status', 'title' => __('catalog::vendor_requests.columns.status'), 'className' => 'vnd-req-col-status'],
        ['data' => 'updated', 'title' => __('catalog::vendor_requests.columns.updated'), 'className' => 'vnd-req-col-date'],
        ['data' => 'actions', 'title' => __('catalog::vendor_requests.columns.actions'), 'orderable' => false, 'searchable' => false, 'className' => 'vnd-req-col-actions'],
    ];
@endphp
<x-vendor::layout :title="__('catalog::vendor_requests.pages.'.$key.'.title')" page="vendor-requests">
    <div class="vnd-requests grid gap-6" data-requests-list data-count-one="{{ __('catalog::vendor_requests.list.count_one') }}" data-total="{{ $stats['total'] }}">
        <x-ui::page-header :title="__('catalog::vendor_requests.pages.'.$key.'.title')" :subtitle="__('catalog::vendor_requests.pages.'.$key.'.subtitle')">
            <x-slot:actions>
                <x-ui::button variant="secondary" icon="download" :href="$exportUrl" :data-export-for="$tableId" class="vnd-req-btn">{{ __('catalog::vendor_requests.list.export') }}</x-ui::button>
                @if ($createUrl)
                    @if ($isManufacturing)
                        <x-ui::button icon="plus" :href="$createUrl" class="vnd-req-btn">{{ __('catalog::vendor_requests.new.'.$key) }}</x-ui::button>
                    @else
                        <x-ui::button icon="plus" data-remote-modal="vendor-request-modal" :data-url="$createUrl" class="vnd-req-btn">{{ __('catalog::vendor_requests.new.'.$key) }}</x-ui::button>
                    @endif
                @endif
            </x-slot:actions>
        </x-ui::page-header>

        @include('catalog::vendor.requests._hub-tabs', ['active' => $key])

        <x-vendor::stat-cards class="vnd-req-stats" :label="__('catalog::vendor_requests.stats.label')" :items="[
            ['key' => 'total', 'label' => __('catalog::vendor_requests.stats.total'), 'value' => $number($stats['total']), 'note' => __('catalog::vendor_requests.stats.total_hint_'.$key), 'art' => 'kpi-requests.gif', 'size' => 130],
            ['key' => 'open', 'label' => __('catalog::vendor_requests.stats.open'), 'value' => $number($stats['open']), 'note' => __('catalog::vendor_requests.stats.open_hint'), 'art' => 'kpi-outstanding.gif', 'size' => 72],
            ['key' => 'completed', 'label' => __('catalog::vendor_requests.stats.completed'), 'value' => $number($stats['completed']), 'note' => __('catalog::vendor_requests.stats.completed_hint'), 'art' => 'kpi-paid.gif', 'size' => 38],
        ]" />

        <x-ui::datatable
            :id="$tableId"
            class="vnd-req-table"
            :url="$dataUrl"
            :columns="$columns"
            :order="[[count($columns) - 2, 'desc']]"
            :empty-title="__('catalog::vendor_requests.list.empty_title')"
            :empty-description="__('catalog::vendor_requests.list.empty_description_'.$key)"
        >
            <x-slot:filters>
                <x-vendor::queue-head
                    :target="$tableId"
                    :title="__('catalog::vendor_requests.list.title')"
                    :count-text="__('catalog::vendor_requests.list.count')"
                    :initial="$stats['total']"
                    :search-placeholder="__('catalog::vendor_requests.list.search')"
                >
                    <x-slot:more>
                        <x-ui::select name="status" :label="__('catalog::vendor_requests.filters.status')" :options="$statuses" :placeholder="__('catalog::vendor_requests.filters.all')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor_requests.filters.status')" />
                    </x-slot:more>
                </x-vendor::queue-head>
            </x-slot:filters>
            @if ($createUrl)
                <x-slot:empty>
                    @if ($isManufacturing)
                        <x-ui::button icon="plus" :href="$createUrl">{{ __('catalog::vendor_requests.new.'.$key) }}</x-ui::button>
                    @else
                        <x-ui::button icon="plus" data-remote-modal="vendor-request-modal" :data-url="$createUrl">{{ __('catalog::vendor_requests.new.'.$key) }}</x-ui::button>
                    @endif
                </x-slot:empty>
            @endif
        </x-ui::datatable>
    </div>

    @if ($createUrl && ! $isManufacturing)
        <x-ui::modal id="vendor-request-modal" :title="__('catalog::vendor_requests.new.'.$key)" :subtitle="__('catalog::vendor_requests.create.'.$key.'_subtitle')" size="xl">
            @include('catalog::admin.partials.remote-states', ['error' => __('catalog::requests.thread.load_error')])
            <x-slot:footer>
                <x-ui::button variant="secondary" data-overlay-close>{{ __('catalog::vendor_requests.create.cancel') }}</x-ui::button>
                <x-ui::button type="submit" form="vendor-request-form" icon="plus" data-remote-submit>{{ __('catalog::vendor_requests.create.submit') }}</x-ui::button>
            </x-slot:footer>
        </x-ui::modal>
    @endif
</x-vendor::layout>
