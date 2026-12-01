{{--
    Own products inventory (VEN-016b, Tenant Panel Layout 12:17880, mobile 12:23071): header
    "Own Products" + Add product, the mobile KPI stack (Products in orange, Active · Featured),
    count chips (quick filters, Low stock = stock ≤ min stock or the store threshold), the
    threshold note with its settings link, filters (search, status, stock, sort) and the card
    grid with the inline stock / min-stock / manage-stock editor.
    Data: $counts, $lowStockThreshold, $settingsUrl, $statusOptions, $stockOptions,
    $sortOptions, $dataUrl.
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.own-products.manage');
    $actions = $canManage ? view('catalog::vendor.partials._button', ['href' => vendor_route('catalog.own-products.create'), 'icon' => 'plus', 'label' => __('catalog::vendor.own.add'), 'variant' => 'primary'])->render() : null;
    $number = static fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
@endphp
<x-vendor::layout :title="__('catalog::vendor.own.inventory_title')" page="vendor-catalog">
    @include('catalog::vendor.partials._welcome', array_filter(['title' => __('catalog::vendor.own.inventory_title'), 'subtitle' => __('catalog::vendor.own.inventory_subtitle'), 'actions' => $actions]))

    {{-- Mobile KPI stack (12:23071): Products (orange) + Active · Featured. --}}
    <div class="grid gap-3 sm:hidden" data-reveal="fade-up">
        <div class="vnd-inv-kpi vnd-inv-kpi-primary">
            <span class="text-base font-medium">{{ __('catalog::vendor.counts.products') }}</span>
            <strong class="text-5xl font-bold leading-none" dir="ltr">{{ $number((int) $counts['total']) }}</strong>
            <span class="text-xs">{{ __('catalog::vendor.counts.products_hint') }}</span>
        </div>
        <div class="vnd-inv-kpi grid-cols-2">
            <div class="grid gap-1">
                <span class="text-sm text-ink-muted">{{ __('catalog::vendor.counts.active') }}</span>
                <strong class="text-5xl font-bold leading-none text-ink" dir="ltr">{{ $number((int) $counts['active']) }}</strong>
                <span class="text-xs text-ink-muted">{{ __('catalog::vendor.counts.active_hint') }}</span>
            </div>
            <div class="grid gap-1 border-s border-line ps-4">
                <span class="text-sm text-ink-muted">{{ __('catalog::vendor.counts.featured') }}</span>
                <strong class="text-5xl font-bold leading-none text-ink" dir="ltr">{{ $number((int) $counts['featured']) }}</strong>
                <span class="text-xs text-ink-muted">{{ __('catalog::vendor.counts.featured_hint') }}</span>
            </div>
        </div>
    </div>

    <div class="grid gap-3">
        @include('catalog::vendor.partials._counts', ['target' => 'own-inventory', 'counts' => $counts])
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-muted" data-reveal="fade-up">
            <x-ui::icon name="info" :size="16" />
            {{ __('catalog::vendor.own.threshold_note', ['count' => $number((int) $lowStockThreshold)]) }}
            @if ($settingsUrl)
                <a href="{{ $settingsUrl }}" class="font-medium text-ink-brand hover:underline">{{ __('catalog::vendor.own.threshold_link') }}</a>
            @endif
        </p>
    </div>

    <x-ui::datatable
        id="own-inventory"
        class="vnd-card-grid"
        :url="$dataUrl"
        :stack="false"
        :page-length="12"
        :per-page="[12, 24, 48]"
        :columns="[['data' => 'card', 'title' => __('catalog::vendor.own.inventory_title'), 'orderable' => false, 'searchable' => false]]"
        :empty-title="__('catalog::vendor.own.empty_title')"
        :empty-description="__('catalog::vendor.own.empty_description')"
    >
        <x-slot:filters>
            <x-ui::filters-bar target="own-inventory" :search-placeholder="__('catalog::vendor.products.search')">
                <x-ui::select name="status" :label="__('catalog::vendor.filters.status')" label-hidden :options="$statusOptions" :placeholder="__('catalog::vendor.filters.status')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.status')" class="w-44" />
                <x-ui::select name="stock" :label="__('catalog::vendor.filters.stock')" label-hidden :options="$stockOptions" :placeholder="__('catalog::vendor.filters.stock')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.stock')" class="w-44" />
                <x-ui::select name="sort" :label="__('catalog::vendor.filters.sort')" label-hidden :options="$sortOptions" :placeholder="__('catalog::vendor.filters.sort')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.sort')" class="w-48" />
            </x-ui::filters-bar>
        </x-slot:filters>
        @if ($canManage)
            <x-slot:empty>
                <x-ui::button icon="plus" :href="vendor_route('catalog.own-products.create')">{{ __('catalog::vendor.own.add') }}</x-ui::button>
            </x-slot:empty>
        @endif
    </x-ui::datatable>

    @include('ai::vendor.ad-studio.modal')
</x-vendor::layout>
