{{--
    Vendor › Customers (VEN-025, Figma Tenant Panel 12:15544, mobile 12:23838): header with
    "download report" (filtered CSV) and Add customer (VEN-025a modal), KPI cards (customers,
    active, buyers, average lifetime; Lottie stills + pulsing active dot), and the "Customer
    List" card: live matched count, search + filter drawer (status, orders segment, joined),
    table (ID, customer, contact, orders, status, lifetime value, last order, actions), 12
    rows a page; customer cards on phones.
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = $createUrl !== null;
    $number = fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
@endphp
<x-vendor::layout :title="__('identity::customers.title')" page="vendor-customers">
    <div class="vnd-sales grid gap-6">
        <x-ui::page-header :title="__('identity::customers.title')" :subtitle="__('identity::customers.subtitle')">
            @if ($canManage || $exportUrl)
                <x-slot:actions>
                    @if ($exportUrl)
                        <x-ui::button variant="secondary" icon="download" :href="$exportUrl" data-export-for="vendor-customers">{{ __('identity::customers.report') }}</x-ui::button>
                    @endif
                    @if ($canManage)
                        <x-ui::button icon="plus" data-remote-modal="vendor-customer-modal" :data-url="$createUrl">{{ __('identity::customers.add') }}</x-ui::button>
                    @endif
                </x-slot:actions>
            @endif
        </x-ui::page-header>

        <x-vendor::stat-cards :label="__('identity::customers.kpi_label')" :items="[
            ['key' => 'customers', 'label' => __('identity::customers.kpi.customers'), 'value' => $number($stats['customers']), 'note' => __('identity::customers.kpi.customers_hint'), 'art' => 'kpi-customers.gif', 'size' => 48],
            ['key' => 'active', 'label' => __('identity::customers.kpi.active'), 'value' => $number($stats['active']), 'note' => __('identity::customers.kpi.active_hint'), 'pulse' => true],
            ['key' => 'buyers', 'label' => __('identity::customers.kpi.buyers'), 'value' => $number($stats['buyers']), 'note' => __('identity::customers.kpi.buyers_hint'), 'art' => 'kpi-repeat.gif', 'size' => 49],
            ['key' => 'average', 'label' => __('identity::customers.kpi.average'), 'value' => $stats['average']->format(), 'note' => __('identity::customers.kpi.average_hint'), 'art' => 'kpi-collected.gif', 'size' => 42],
        ]" />

        <x-ui::datatable
            id="vendor-customers"
            class="vnd-queue vnd-queue-customers"
            :url="$dataUrl"
            :page-length="12"
            :per-page="[12, 24, 48, 96]"
            :columns="[
                ['data' => 'id', 'title' => __('identity::customers.columns.id'), 'className' => 'vnd-col-id'],
                ['data' => 'customer', 'title' => __('identity::customers.columns.customer'), 'className' => 'vnd-col-customer'],
                ['data' => 'contact', 'title' => __('identity::customers.columns.contact'), 'className' => 'vnd-col-contact'],
                ['data' => 'orders', 'title' => __('identity::customers.columns.orders'), 'className' => 'vnd-col-orders'],
                ['data' => 'status', 'title' => __('identity::customers.columns.status'), 'className' => 'vnd-col-status'],
                ['data' => 'lifetime', 'title' => __('identity::customers.columns.lifetime'), 'className' => 'vnd-col-lifetime'],
                ['data' => 'last_order', 'title' => __('identity::customers.columns.last_order'), 'className' => 'vnd-col-last'],
                ['data' => 'actions', 'title' => __('identity::customers.columns.actions'), 'orderable' => false, 'searchable' => false, 'className' => 'vnd-col-actions'],
            ]"
            :order="[[0, 'desc']]"
            :empty-title="__('identity::customers.empty_title')"
            :empty-description="__('identity::customers.empty_description')"
        >
            <x-slot:filters>
                <x-vendor::queue-head
                    target="vendor-customers"
                    :title="__('identity::customers.list')"
                    :count-text="__('identity::customers.list_count')"
                    :initial="$stats['customers']"
                    :search-placeholder="__('identity::customers.search')"
                >
                    <x-slot:more>
                        <x-ui::select name="status" :label="__('identity::customers.filters.status')" :options="$statuses" :placeholder="__('identity::customers.filters.status')" :search="false" allow-clear data-filter :data-filter-label="__('identity::customers.filters.status')" />
                        <x-ui::select name="segment" :label="__('identity::customers.filters.segment')" :options="$segments" :placeholder="__('identity::customers.filters.segment')" :search="false" allow-clear data-filter :data-filter-label="__('identity::customers.filters.segment')" />
                        <x-ui::daterange name="joined" from-name="from" to-name="to" :label="__('identity::customers.filters.joined')" filter />
                    </x-slot:more>
                </x-vendor::queue-head>
            </x-slot:filters>
            @if ($canManage)
                <x-slot:empty>
                    <x-ui::button icon="plus" data-remote-modal="vendor-customer-modal" :data-url="$createUrl">{{ __('identity::customers.add') }}</x-ui::button>
                </x-slot:empty>
            @endif
        </x-ui::datatable>
    </div>

    @if ($canManage)
        @include('identity::vendor.customers._modal', ['id' => 'vendor-customer-modal', 'title' => __('identity::customers.create_title'), 'form' => 'vendor-customer-form'])
    @endif
</x-vendor::layout>
