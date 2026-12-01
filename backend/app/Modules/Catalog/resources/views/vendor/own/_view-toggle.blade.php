{{--
    Cards / table view toggle of an own-products grid ($target = datatable id). The table is
    drawn by panels/vendor/catalog-lists.js from the rows' `meta`; the choice is kept per
    viewer (localStorage, optional).
--}}
@php
    $labels = [
        'product' => __('catalog::vendor.view.product'),
        'price' => __('catalog::vendor.view.price'),
        'stock' => __('catalog::vendor.edit.stock'),
        'status' => __('catalog::vendor.filters.status'),
        'sold' => __('catalog::vendor.view.sold'),
        'actions' => __('ui.table.actions'),
        'active' => __('catalog::vendor.products.active'),
        'hidden' => __('catalog::vendor.products.hidden'),
        'featured' => __('catalog::vendor.products.featured'),
        'low' => __('catalog::vendor.own.low_stock'),
        'untracked' => __('catalog::vendor.view.untracked'),
        'edit' => __('catalog::vendor.products.edit'),
    ];
@endphp
<div class="vnd-view-toggle" role="group" aria-label="{{ __('catalog::vendor.view.label') }}" data-view-toggle="{{ $target }}"
    data-labels='@json($labels)'>
    <button type="button" data-view="cards" aria-pressed="true" title="{{ __('catalog::vendor.view.cards') }}"><x-ui::icon name="grid" :size="20" /><span class="sr-only">{{ __('catalog::vendor.view.cards') }}</span></button>
    <button type="button" data-view="table" aria-pressed="false" title="{{ __('catalog::vendor.view.table') }}"><x-ui::icon name="list" :size="20" /><span class="sr-only">{{ __('catalog::vendor.view.table') }}</span></button>
</div>
