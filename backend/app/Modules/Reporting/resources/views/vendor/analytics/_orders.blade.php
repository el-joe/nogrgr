{{--
    Orders analytics tab body (VEN-045a, Figma 12:16223 / m 12:24731): KPI row; Gross vs
    Collected line (684) + Status Mix donut (448); Customer momentum bars + Orders vs paid
    line (2 × 566); Monthly performance table; Status table.
--}}
@php
    $charts = collect($summary->charts)->keyBy('id');
    $breakdown = $summary->breakdown ?? ['rows' => [], 'total' => 0];
    $bars = ['success' => '#03AA00', 'warning' => '#F0C800', 'info' => '#424AFF', 'danger' => '#FD6F04', 'brand' => '#FD6F04', 'muted' => '#A3A3A3', 'ink' => '#525252'];
@endphp
@include('reporting::vendor.analytics._kpis')

<div class="grid gap-6 xl:grid-cols-[minmax(0,684fr)_minmax(0,448fr)]">
    @if ($charts->has('gross_vs_collected'))
        @include('reporting::vendor.analytics._chart', ['chart' => $charts['gross_vs_collected']])
    @endif
    @include('reporting::vendor.analytics._mix', [
        'id' => 'status_mix',
        'title' => $charts['status_mix']['title'] ?? __('reporting::vendor_analytics.charts.status_mix.title'),
        'subtitle' => $charts['status_mix']['subtitle'] ?? __('reporting::vendor_analytics.charts.status_mix.subtitle'),
        'rows' => $breakdown['rows'],
        'total' => \App\Modules\Reporting\Support\ReportFormat::number($breakdown['total']),
        'center' => __('reporting::vendor_analytics.page.center.status_mix'),
    ])
</div>

<div class="grid gap-6 lg:grid-cols-2">
    @foreach (['customer_momentum', 'orders_vs_paid'] as $id)
        @if ($charts->has($id))
            @include('reporting::vendor.analytics._chart', ['chart' => $charts[$id]])
        @endif
    @endforeach
</div>

@include('reporting::vendor.analytics._table')

@include('reporting::vendor.analytics._breakdown')
