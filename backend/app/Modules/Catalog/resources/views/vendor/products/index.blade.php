{{--
    Vendor › Products (VEN-010, Tenant Panel Layout 12:12968, mobile 12:21178): welcome header
    with the search box (Figma "Frame 18"), Products / Own products / New / Categories pill
    tabs + Add product, the count chips (quick status / stock filters from $counts), the
    filters bar (status, stock, category, sort, search by photo, export) and the server-side
    card grid of the store's imported central products (12 per page, Figma pager). Selected
    cards get one markup at once (queued run). Modals: price list (VEN-010a), shipping details
    (VEN-010e, 12:16200), request a change (VEN-013a), AI Advertising Studio (VEN-010c).
    Data: $categoryOptions, $newCount, $counts, $statusOptions, $stockOptions, $sortOptions,
    $dataUrl, $imageSearchUrl (null when AI image search is off).
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
    $canExport = (bool) $staff?->can('catalog.products.export');
    $canOwn = (bool) $staff?->can('catalog.own-products.manage');
@endphp
<x-vendor::layout :title="__('catalog::vendor.products.title')" page="vendor-catalog">
    @include('catalog::vendor.partials._welcome', ['search' => 'store-products', 'searchPlaceholder' => __('catalog::vendor.products.search')])

    <x-vendor::setup-banner :step="\App\Modules\Platform\Enums\SetupStep::Theme" class="mt-4" />

    <div class="flex flex-wrap items-center justify-between gap-4">
        @include('catalog::vendor.partials._tabs', ['active' => 'products'])
        @if ($canOwn)
            <a href="{{ vendor_route('catalog.own-products.create') }}" class="vnd-cta vnd-cta-primary w-full sm:w-[222px]" data-reveal="fade-up"><x-ui::icon name="plus" :size="22" />{{ __('catalog::vendor.own.add') }}</a>
        @endif
    </div>

    @if ($newCount > 0 && $canManage)
        <a href="{{ vendor_route('catalog.products.new') }}" class="inline-flex items-center gap-2 justify-self-start rounded-full bg-primary-subtle px-4 py-2 text-sm font-medium text-ink-brand hover:bg-primary hover:text-on-primary">
            <x-ui::icon name="sparkles" :size="18" />{{ trans_choice('catalog::vendor.new.banner', $newCount, ['count' => number_format($newCount)]) }}
        </a>
    @endif

    @include('catalog::vendor.partials._counts', ['target' => 'store-products', 'counts' => $counts])

    <x-ui::datatable
        id="store-products"
        class="vnd-card-grid"
        :url="$dataUrl"
        :selectable="$canManage"
        :stack="false"
        :page-length="12"
        :per-page="[12, 24, 48]"
        :columns="[['data' => 'card', 'title' => __('catalog::vendor.products.title'), 'orderable' => false, 'searchable' => false]]"
        :empty-title="__('catalog::vendor.products.empty_title')"
        :empty-description="__('catalog::vendor.products.empty_description')"
    >
        <x-slot:filters>
            <x-ui::filters-bar target="store-products" :search="false">
                <x-ui::select name="status" :label="__('catalog::vendor.filters.status')" label-hidden :options="$statusOptions" :placeholder="__('catalog::vendor.filters.status')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.status')" class="w-44" />
                <x-ui::select name="stock" :label="__('catalog::vendor.filters.stock')" label-hidden :options="$stockOptions" :placeholder="__('catalog::vendor.filters.stock')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.stock')" class="w-44" />
                <x-ui::select name="category_id" :label="__('catalog::vendor.filters.category')" label-hidden :options="$categoryOptions" :placeholder="__('catalog::vendor.filters.category')" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.category')" class="w-56" />
                <x-ui::select name="sort" :label="__('catalog::vendor.filters.sort')" label-hidden :options="$sortOptions" :placeholder="__('catalog::vendor.filters.sort')" :search="false" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.sort')" class="w-48" />
                @if ($imageSearchUrl)
                    @include('catalog::vendor.products._image-search', ['target' => 'store-products', 'url' => $imageSearchUrl])
                @endif
                @if ($canExport)
                    <x-slot:end>
                        <x-ui::button variant="secondary" icon="download" :href="vendor_route('catalog.products.export')" data-export-for="store-products">{{ __('catalog::vendor.products.export') }}</x-ui::button>
                    </x-slot:end>
                @endif
            </x-ui::filters-bar>
        </x-slot:filters>
        @if ($canManage)
            <x-slot:bulk>
                <x-ui::button size="sm" variant="ghost" icon="percent" data-bulk-markup data-overlay-open="bulk-markup-modal">{{ __('catalog::vendor.price_list.bulk') }}</x-ui::button>
                <x-ui::button size="sm" variant="ghost" icon="eye" data-bulk-toggle :data-done-label="__('catalog::vendor.products.bulk_done')" data-field="is_active" data-value="1" :data-url-template="vendor_route('catalog.products.active', ['product' => '__ID__'])">{{ __('catalog::vendor.products.bulk_show') }}</x-ui::button>
                <x-ui::button size="sm" variant="ghost" icon="x-circle" data-bulk-toggle :data-done-label="__('catalog::vendor.products.bulk_done')" data-field="is_active" data-value="0" :data-url-template="vendor_route('catalog.products.active', ['product' => '__ID__'])">{{ __('catalog::vendor.products.bulk_hide') }}</x-ui::button>
                <x-ui::button size="sm" variant="ghost" icon="star" data-bulk-toggle :data-done-label="__('catalog::vendor.products.bulk_done')" data-field="is_featured" data-value="1" :data-url-template="vendor_route('catalog.products.featured', ['product' => '__ID__'])">{{ __('catalog::vendor.products.bulk_feature') }}</x-ui::button>
            </x-slot:bulk>
        @endif
        @if ($canManage)
            <x-slot:empty>
                <x-ui::button icon="plus" :href="vendor_route('catalog.products.new')">{{ __('catalog::vendor.new.browse') }}</x-ui::button>
            </x-slot:empty>
        @endif
    </x-ui::datatable>

    @include('catalog::vendor.products._modals', ['canManage' => $canManage])
    @include('ai::vendor.ad-studio.modal')
    {{-- Card ⋯ menu: social posts, AI price data, translate, share (decision #218). --}}
    @include('ai::vendor.product-actions.modals')
</x-vendor::layout>
