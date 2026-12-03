{{--
    Vendor › Products › New products (VEN-011, decision #181; desktop = client "New in
    products" grid 12:13819, mobile 12:21874; cards in _new-card). Central products the
    platform published in the store's categories (or assigned to it) wait here until the
    vendor decides: Pending (approve = add to store, reject) and Rejected (restore).
    Approving = store_products rows only (central data is never copied, decision #65);
    rejecting = one slim row; pending itself is computed, never stored.
    A store without approved categories is offered nothing (decision #197): the page says so
    and links to Catalog › Categories, where the store requests its selling categories.
    Data: $tab (NewProductTab), $pendingCount, $rejectedCount, $categoryOptions, $hasCategories.
--}}
@php
    use App\Modules\Catalog\Enums\NewProductTab;

    $canManage = (bool) auth('vendor')->user()?->can('catalog.products.manage');
    $pending = $tab === NewProductTab::Pending;
    $tabItems = [];

    foreach (NewProductTab::cases() as $case) {
        $tabItems[$case->value] = [
            'label' => $case->label(),
            'count' => number_format($case === NewProductTab::Pending ? $pendingCount : $rejectedCount),
            'href' => vendor_route('catalog.products.new', $case === NewProductTab::Pending ? [] : ['tab' => $case->value]),
        ];
    }
@endphp
<x-vendor::layout :title="__('catalog::vendor.new.title')" page="vendor-catalog">
    <div data-live="new-products-welcome">
        @include('catalog::vendor.partials._welcome', ['title' => __('catalog::vendor.new.title'), 'subtitle' => trans_choice('catalog::vendor.new.subtitle', $pendingCount, ['count' => number_format($pendingCount)])])
    </div>

    <div class="flex flex-wrap items-center justify-between gap-4">
        @include('catalog::vendor.partials._tabs', ['active' => 'new'])
        <div data-live="new-products-approve-all">
            @if ($canManage && $pending && $pendingCount > 0)
                <x-ui::button variant="secondary" icon="plus" :data-import-all="vendor_route('catalog.products.new.import')" :data-confirm-title="__('catalog::vendor.new.add_all_title')" :data-confirm-text="trans_choice('catalog::vendor.new.add_all_message', $pendingCount, ['count' => number_format($pendingCount)])">{{ __('catalog::vendor.new.add_all') }}</x-ui::button>
            @endif
        </div>
    </div>

    @unless ($hasCategories)
        <x-ui::card data-no-categories data-reveal="fade-up">
            <x-ui::empty-state icon="layers" :title="__('catalog::vendor.new.no_categories_title')" :description="__('catalog::vendor.new.no_categories_description')">
                @if (auth('vendor')->user()?->can('catalog.categories.view'))
                    <x-ui::button icon="layers" :href="vendor_route('catalog.categories.index').'#category-change-title'">{{ __('catalog::vendor.new.no_categories_action') }}</x-ui::button>
                @endif
            </x-ui::empty-state>
        </x-ui::card>
    @endunless

    <x-ui::tabs id="new-products-tabs" variant="segmented" :active="$tab->value" :label="__('catalog::vendor.new.tabs.label')" :items="$tabItems" />

    <x-ui::datatable
        id="new-products"
        class="vnd-card-grid"
        :url="vendor_route('catalog.products.new.data', ['tab' => $tab->value])"
        :selectable="$canManage"
        :stack="false"
        :page-length="12"
        :per-page="[12, 24, 48]"
        :columns="[['data' => 'card', 'title' => __('catalog::vendor.new.title'), 'orderable' => false, 'searchable' => false]]"
        :empty-title="__('catalog::vendor.new.'.($pending ? 'empty_title' : 'rejected_empty_title'))"
        :empty-description="__('catalog::vendor.new.'.($pending ? 'empty_description' : 'rejected_empty_description'))"
    >
        <x-slot:filters>
            <x-ui::filters-bar target="new-products" :search-placeholder="__('catalog::vendor.products.search')">
                <x-ui::select name="category_id" :label="__('catalog::vendor.filters.category')" label-hidden :options="$categoryOptions" :placeholder="__('catalog::vendor.filters.category')" allow-clear data-filter :data-filter-label="__('catalog::vendor.filters.category')" class="w-56" />
            </x-ui::filters-bar>
        </x-slot:filters>
        @if ($canManage)
            <x-slot:bulk>
                @if ($pending)
                    <x-ui::button size="sm" variant="ghost" icon="check" data-bulk-review :data-url="vendor_route('catalog.products.new.import')">{{ __('catalog::vendor.new.approve_selected') }}</x-ui::button>
                    <x-ui::button size="sm" variant="ghost" icon="x" data-bulk-review :data-url="vendor_route('catalog.products.new.reject')" :data-confirm-title="__('catalog::vendor.new.reject_selected_title')" :data-confirm-text="__('catalog::vendor.new.reject_selected_message')">{{ __('catalog::vendor.new.reject_selected') }}</x-ui::button>
                @else
                    <x-ui::button size="sm" variant="ghost" icon="refresh" data-bulk-review :data-url="vendor_route('catalog.products.new.restore')">{{ __('catalog::vendor.new.restore_selected') }}</x-ui::button>
                @endif
            </x-slot:bulk>
        @endif
        <x-slot:empty>
            @if ($pending)
                <x-ui::button variant="secondary" icon="box" :href="vendor_route('catalog.products.index')">{{ __('catalog::vendor.new.back') }}</x-ui::button>
            @else
                <x-ui::button variant="secondary" icon="box" :href="vendor_route('catalog.products.new')">{{ __('catalog::vendor.new.back_pending') }}</x-ui::button>
            @endif
        </x-slot:empty>
    </x-ui::datatable>

    <x-ui::modal id="new-preview-modal" :title="__('catalog::vendor.new.preview_title')" :subtitle="__('catalog::vendor.new.preview_subtitle')">
        @include('catalog::admin.partials.remote-states', ['error' => __('catalog::vendor.new.load_error')])
        <x-slot:footer>
            <x-ui::button variant="secondary" data-overlay-close>{{ __('catalog::vendor.close') }}</x-ui::button>
            @if ($canManage)
                @if ($pending)
                    <x-ui::button variant="secondary" icon="x" data-preview-review :data-url="vendor_route('catalog.products.new.reject')" data-remote-submit>{{ __('catalog::vendor.new.reject') }}</x-ui::button>
                    <x-ui::button icon="check" data-preview-review :data-url="vendor_route('catalog.products.new.import')" data-remote-submit>{{ __('catalog::vendor.new.approve') }}</x-ui::button>
                @else
                    <x-ui::button icon="refresh" data-preview-review :data-url="vendor_route('catalog.products.new.restore')" data-remote-submit>{{ __('catalog::vendor.new.restore') }}</x-ui::button>
                @endif
            @endif
        </x-slot:footer>
    </x-ui::modal>
</x-vendor::layout>
