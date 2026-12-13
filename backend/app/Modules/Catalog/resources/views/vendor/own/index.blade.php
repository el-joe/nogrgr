{{--
    Vendor › Own products (VEN-016, Tenant Panel Layout 12:13819 "New in products" grid,
    mobile 12:21874): welcome header with search, pill tabs + Add product, count chips
    (quick filters), filters bar (status, stock, section, sort) with the cards / table view
    toggle, then the server-side grid of every own product (12 per page). The table view is
    drawn from the rows' `meta` (name, sku, price, stock, status, sold). Section "See all"
    pages (VEN-016a) stay reachable from the section filter.
    Data: $total, $counts, $statusOptions, $stockOptions, $sortOptions, $dataUrl.
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.own-products.manage');
@endphp
<x-vendor::layout :title="__('catalog::vendor.own.title')" page="vendor-catalog">
    @include('catalog::vendor.partials._welcome', ['search' => 'own-products', 'searchPlaceholder' => __('catalog::vendor.products.search')])

    <div class="flex flex-wrap items-center justify-between gap-4">
        @include('catalog::vendor.partials._tabs', ['active' => 'own'])
        @if ($canManage)
            <a href="{{ vendor_route('catalog.own-products.create') }}" class="vnd-cta vnd-cta-primary w-full sm:w-[222px]" data-reveal="fade-up"><x-ui::icon name="plus" :size="22" />{{ __('catalog::vendor.own.add') }}</a>
        @endif
    </div>

    @if ($total > 0)
        @include('catalog::vendor.partials._counts', ['target' => 'own-products', 'counts' => $counts])
    @endif

    <x-ui::datatable
        id="own-products"
        class="vnd-card-grid"
        :url="$dataUrl"
        :stack="false"
        :page-length="12"
        :per-page="[12, 24, 48]"
        :columns="[['data' => 'card', 'title' => __('catalog::vendor.own.title'), 'orderable' => false, 'searchable' => false]]"
        :empty-title="__('catalog::vendor.own.empty_title')"
        :empty-description="__('catalog::vendor.own.empty_description')"
    >
        <x-slot:filters>
            <x-ui::filters-bar target="own-products" :search="false">
                <x-ui::select name="status" :label="__('catalog::vendor.filters.status')" label-hidden :options="$statusOptions" :placeholder="__('catalog::vendor.filters.status')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.status')" class="w-44" />
                <x-ui::select name="stock" :label="__('catalog::vendor.filters.stock')" label-hidden :options="$stockOptions" :placeholder="__('catalog::vendor.filters.stock')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.stock')" class="w-44" />
                <x-ui::select name="section" :label="__('catalog::vendor.filters.section')" label-hidden :options="\App\Modules\Catalog\Enums\OwnProductSection::options()" :placeholder="__('catalog::vendor.filters.section')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.section')" class="w-44" />
                <x-ui::select name="sort" :label="__('catalog::vendor.filters.sort')" label-hidden :options="$sortOptions" :placeholder="__('catalog::vendor.filters.sort')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.sort')" class="w-48" />
                <x-slot:end>
                    @include('catalog::vendor.own._view-toggle', ['target' => 'own-products'])
                </x-slot:end>
            </x-ui::filters-bar>
        </x-slot:filters>
        @if ($canManage)
            <x-slot:empty>
                <x-ui::button icon="plus" :href="vendor_route('catalog.own-products.create')">{{ __('catalog::vendor.own.add') }}</x-ui::button>
            </x-slot:empty>
        @endif
    </x-ui::datatable>

    @include('ai::vendor.ad-studio.modal')
    @include('ai::vendor.product-actions.modals')
</x-vendor::layout>
