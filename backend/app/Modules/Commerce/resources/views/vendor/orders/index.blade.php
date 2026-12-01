{{--
    Vendor › Orders (VEN-020, Figma 12:15191 / mobile 12:23476): header + "download report"
    (filtered CSV), KPI cards (orders, paid, processing, collected; Lottie stills), the
    "vendor owes platform" note when $stats['owed'] is positive, and the "Order Queue" card:
    live matched count, search + filter drawer (status, payment, gateway, type, dates),
    table (order, customer, value, commission, owed, status, gateway, placed at, actions),
    12 rows a page; order cards on phones.
--}}
@php
    $staff = auth('vendor')->user();
    $owed = $stats['owed'] ?? null;
@endphp
<x-vendor::layout :title="__('commerce::vendor_orders.title')" page="vendor-orders">
    <div class="vnd-sales grid gap-6">
        <x-ui::page-header :title="__('commerce::vendor_orders.title')" :subtitle="__('commerce::vendor_orders.subtitle')">
            @if ($exportUrl)
                <x-slot:actions>
                    <x-ui::button variant="secondary" icon="download" :href="$exportUrl" data-export-for="vendor-orders" class="vnd-report-btn">{{ __('commerce::vendor_orders.report') }}</x-ui::button>
                </x-slot:actions>
            @endif
        </x-ui::page-header>

        <x-vendor::setup-banner :step="\App\Modules\Platform\Enums\SetupStep::PaymentReadiness" />

        <x-vendor::stat-cards :label="__('commerce::vendor_orders.kpi_label')" :items="[
            ['key' => 'orders', 'label' => __('commerce::vendor_orders.kpi.orders'), 'value' => \Illuminate\Support\Number::format($stats['orders'], locale: \App\Shared\Support\Locale::numberLocale()), 'note' => __('commerce::vendor_orders.kpi.orders_hint'), 'art' => 'kpi-orders.gif', 'size' => 72],
            ['key' => 'paid', 'label' => __('commerce::vendor_orders.kpi.paid'), 'value' => \Illuminate\Support\Number::format($stats['paid'], locale: \App\Shared\Support\Locale::numberLocale()), 'note' => __('commerce::vendor_orders.kpi.paid_hint'), 'art' => 'kpi-paid.gif', 'size' => 38],
            ['key' => 'processing', 'label' => __('commerce::vendor_orders.kpi.processing'), 'value' => \Illuminate\Support\Number::format($stats['processing'], locale: \App\Shared\Support\Locale::numberLocale()), 'note' => __('commerce::vendor_orders.kpi.processing_hint'), 'art' => 'kpi-outstanding.gif', 'size' => 72],
            ['key' => 'collected', 'label' => __('commerce::vendor_orders.kpi.collected'), 'value' => $stats['collected']->format(), 'note' => __('commerce::vendor_orders.kpi.collected_hint'), 'art' => 'kpi-collected.gif', 'size' => 42],
        ]" />

        @if ($owed?->isPositive())
            <div class="vnd-owed flex flex-wrap items-center justify-between gap-3 rounded-[12px] bg-[#1a1a1a] dark:bg-[#262626] px-4 py-3 text-white" role="note" data-reveal="fade-up">
                <p class="flex items-center gap-2 text-sm">
                    <x-ui::icon name="info" :size="18" class="shrink-0 text-primary" />
                    <span>{!! __('commerce::vendor_orders.owed_banner', ['amount' => '<bdi dir="ltr">'.e($owed->format()).'</bdi>']) !!}</span>
                </p>
                @if ($staff?->can('finance.purchases.view'))
                    <x-ui::button size="sm" icon="credit-card" :href="vendor_route('finance.purchases.index')">{{ __('commerce::vendor_orders.owed_pay') }}</x-ui::button>
                @endif
            </div>
        @endif

        <x-ui::datatable
            id="vendor-orders"
            class="vnd-queue vnd-queue-orders"
            :url="$dataUrl"
            :page-length="12"
            :per-page="[12, 24, 48, 96]"
            :columns="[
                ['data' => 'order', 'title' => __('commerce::vendor_orders.columns.order'), 'className' => 'vnd-col-order'],
                ['data' => 'customer', 'title' => __('commerce::vendor_orders.columns.customer'), 'className' => 'vnd-col-customer'],
                ['data' => 'value', 'title' => __('commerce::vendor_orders.columns.value'), 'className' => 'vnd-col-value'],
                ['data' => 'commission', 'title' => __('commerce::vendor_orders.columns.commission'), 'className' => 'vnd-col-commission'],
                ['data' => 'owed', 'title' => __('commerce::vendor_orders.owed'), 'orderable' => false, 'className' => 'vnd-col-owed'],
                ['data' => 'status', 'title' => __('commerce::vendor_orders.columns.status'), 'className' => 'vnd-col-status'],
                ['data' => 'gateway', 'title' => __('commerce::vendor_orders.columns.gateway'), 'className' => 'vnd-col-gateway'],
                ['data' => 'placed', 'title' => __('commerce::vendor_orders.columns.placed'), 'className' => 'vnd-col-placed'],
                ['data' => 'actions', 'title' => __('commerce::vendor_orders.columns.actions'), 'orderable' => false, 'searchable' => false, 'className' => 'vnd-col-actions'],
            ]"
            :order="[[7, 'desc']]"
            :empty-title="__('commerce::vendor_orders.empty_title')"
            :empty-description="__('commerce::vendor_orders.empty_description')"
        >
            <x-slot:filters>
                <x-vendor::queue-head
                    target="vendor-orders"
                    :title="__('commerce::vendor_orders.queue')"
                    :count-text="__('commerce::vendor_orders.queue_count')"
                    :initial="$stats['orders']"
                    :search-placeholder="__('commerce::vendor_orders.search')"
                >
                    <x-slot:more>
                        <x-ui::select name="status" :label="__('commerce::vendor_orders.filters.status')" :options="$statuses" :placeholder="__('commerce::vendor_orders.filters.status')" :search="false" allow-clear data-filter :data-filter-label="__('commerce::vendor_orders.filters.status')" />
                        <x-ui::select name="payment" :label="__('commerce::vendor_orders.filters.payment')" :options="$payments" :placeholder="__('commerce::vendor_orders.filters.payment')" :search="false" allow-clear data-filter :data-filter-label="__('commerce::vendor_orders.filters.payment')" />
                        <x-ui::select name="gateway" :label="__('commerce::vendor_orders.filters.gateway')" :options="$gateways" :placeholder="__('commerce::vendor_orders.filters.gateway')" allow-clear data-filter :data-filter-label="__('commerce::vendor_orders.filters.gateway')" />
                        <x-ui::select name="kind" :label="__('commerce::vendor_orders.filters.kind')" :options="$kinds" :placeholder="__('commerce::vendor_orders.filters.kind')" :search="false" allow-clear data-filter :data-filter-label="__('commerce::vendor_orders.filters.kind')" />
                        <x-ui::daterange name="placed" from-name="from" to-name="to" :label="__('commerce::vendor_orders.filters.date')" filter />
                    </x-slot:more>
                </x-vendor::queue-head>
            </x-slot:filters>
        </x-ui::datatable>
    </div>

    <x-ui::modal id="vendor-order-modal" size="lg" :title="__('commerce::vendor_orders.update_shipping')">
        @include('commerce::admin.partials.remote-states')
    </x-ui::modal>
</x-vendor::layout>
