{{--
    Vendor › Store design › Menus: Footer tab — footer columns (drag to sort, rename, delete)
    each with its links (drag to sort or onto another column, on / off, edit, delete) and the
    footer bottom bar; "Restore theme footer". Header tab — the header bar links. Every theme
    footer / header renders these links in its own design. Add / edit in #menus-modal.
--}}
@php
    $tab = in_array(request()->query('tab'), ['footer', 'header'], true) ? request()->query('tab') : 'footer';
    $tenant = tenant();
    $storeUrl = $tenant instanceof \App\Modules\Platform\Models\Tenant ? \App\Modules\Platform\Services\StoreSettingsService::storeUrl($tenant) : null;
    $tabItems = ['footer' => __('content::store_menus.tabs.footer'), 'header' => __('content::store_menus.tabs.header')];
@endphp
<x-vendor::layout :title="__('content::store_menus.title')" page="vendor-menus">
    <div class="grid gap-6">
        <x-ui::page-header :title="__('content::store_menus.title')" :subtitle="__('content::store_menus.subtitle')" :breadcrumbs="[__('content::store_menus.crumb') => null, __('content::store_menus.title') => null]">
            <x-slot:actions>
                @if ($canManage)
                    <x-ui::button variant="secondary" icon="refresh" :data-confirm="__('content::store_menus.reset.message')" :data-confirm-title="__('content::store_menus.reset.title')" :data-confirm-label="__('content::store_menus.reset.confirm')" data-confirm-tone="brand" data-confirm-method="POST" :data-confirm-url="vendor_route('store.menus.reset')">{{ __('content::store_menus.reset.button') }}</x-ui::button>
                @endif
                @if ($storeUrl)
                    <x-ui::button variant="secondary" icon="eye" :href="$storeUrl" target="_blank" rel="noopener">{{ __('content::store_menus.preview_store') }}</x-ui::button>
                @endif
            </x-slot:actions>
            <x-slot:tabs>
                <x-ui::tabs id="menus-tabs" :items="$tabItems" :label="__('content::store_menus.title')" />
            </x-slot:tabs>
        </x-ui::page-header>

        @unless ($canManage)
            <div class="flex items-center gap-3 rounded-card bg-info-bg px-4 py-3 text-sm text-ink" role="status">
                <x-ui::icon name="info" :size="16" class="shrink-0 text-info" />{{ __('content::store_menus.read_only') }}
            </div>
        @endunless

        <x-ui::tab-panel tabs="menus-tabs" key="footer" :active="$tab === 'footer'">
            <div class="grid gap-6">
                <x-ui::card :title="__('content::store_menus.columns.title')" :subtitle="__('content::store_menus.columns.help')">
                    @if ($canManage)
                        <x-slot:actions>
                            <x-ui::button size="sm" icon="plus" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.columns.create')" :disabled="$columns->count() >= $limits['columns']">{{ __('content::store_menus.columns.add') }}</x-ui::button>
                        </x-slot:actions>
                    @endif
                    @if ($columns->isEmpty())
                        <x-ui::empty-state compact icon="grid" :title="__('content::store_menus.columns.empty')" :description="__('content::store_menus.columns.empty_help')">
                            @if ($canManage)
                                <x-ui::button size="sm" icon="plus" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.columns.create')">{{ __('content::store_menus.columns.add') }}</x-ui::button>
                            @endif
                        </x-ui::empty-state>
                    @else
                        <ol class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3" role="list" @if ($canManage) data-column-sort="{{ vendor_route('store.menus.columns.sort') }}" @endif>
                            @foreach ($columns as $column)
                                @php($columnTitle = (string) $column->title)
                                <li class="grid content-start gap-3 rounded-card border border-line bg-subtle p-3" data-id="{{ $column->id }}">
                                    <div class="flex items-center gap-2">
                                        @if ($canManage)
                                            <button type="button" class="grid size-8 shrink-0 cursor-grab place-items-center rounded-control text-ink-muted hover:bg-surface hover:text-ink active:cursor-grabbing" data-column-handle aria-label="{{ __('content::store_menus.columns.drag', ['title' => $columnTitle]) }}" title="{{ __('content::store_menus.columns.drag', ['title' => $columnTitle]) }}">
                                                <x-ui::icon name="menu" :size="16" />
                                            </button>
                                        @endif
                                        <h3 class="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{{ $columnTitle }}</h3>
                                        <span class="shrink-0 text-xs text-ink-secondary">{{ trans_choice('content::store_menus.columns.links_count', $column->links->count(), ['count' => $column->links->count()]) }}</span>
                                        @if ($canManage)
                                            <x-ui::row-actions>
                                                <x-ui::dropdown-item icon="edit" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.columns.edit', ['column' => $column->id])">{{ __('content::store_menus.columns.edit') }}</x-ui::dropdown-item>
                                                <x-ui::dropdown-divider />
                                                <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('content::store_menus.columns.delete_message')" :data-confirm-title="__('content::store_menus.columns.delete_title', ['title' => $columnTitle])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('store.menus.columns.destroy', ['column' => $column->id])">{{ __('content::store_menus.columns.delete') }}</x-ui::dropdown-item>
                                            </x-ui::row-actions>
                                        @endif
                                    </div>
                                    @include('storefront::vendor.menus._link-list', ['links' => $column->links, 'placement' => 'footer', 'column' => $column->id, 'empty' => __('content::store_menus.columns.empty_column')])
                                    @if ($canManage)
                                        <x-ui::button size="sm" variant="ghost" icon="plus" class="justify-self-start" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.links.create', ['placement' => 'footer', 'column' => $column->id])" :disabled="$column->links->count() >= $limits['column']">{{ __('content::store_menus.links.add') }}</x-ui::button>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </x-ui::card>

                <x-ui::card :title="__('content::store_menus.legal.title')" :subtitle="__('content::store_menus.legal.help')">
                    @if ($canManage)
                        <x-slot:actions>
                            <x-ui::button size="sm" icon="plus" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.links.create', ['placement' => 'legal'])" :disabled="$legalLinks->count() >= $limits['legal']">{{ __('content::store_menus.links.add') }}</x-ui::button>
                        </x-slot:actions>
                    @endif
                    @include('storefront::vendor.menus._link-list', ['links' => $legalLinks, 'placement' => 'legal', 'column' => null, 'empty' => __('content::store_menus.legal.empty_help')])
                </x-ui::card>
            </div>
        </x-ui::tab-panel>

        <x-ui::tab-panel tabs="menus-tabs" key="header" :active="$tab === 'header'">
            <x-ui::card :title="__('content::store_menus.header.title')" :subtitle="__('content::store_menus.header.help', ['max' => $limits['header']])">
                @if ($canManage)
                    <x-slot:actions>
                        <x-ui::button size="sm" icon="plus" data-remote-modal="menus-modal" :data-url="vendor_route('store.menus.links.create', ['placement' => 'header'])" :disabled="$headerLinks->count() >= $limits['header']">{{ __('content::store_menus.links.add') }}</x-ui::button>
                    </x-slot:actions>
                @endif
                @include('storefront::vendor.menus._link-list', ['links' => $headerLinks, 'placement' => 'header', 'column' => null, 'empty' => __('content::store_menus.header.empty_help')])
            </x-ui::card>
        </x-ui::tab-panel>
    </div>

    @if ($canManage)
        <x-ui::modal id="menus-modal" :title="__('content::store_menus.links.create_title')">
            @include('commerce::admin.partials.remote-states')
            <x-slot:footer>
                <x-ui::button variant="secondary" data-overlay-close>{{ __('content::store_menus.cancel') }}</x-ui::button>
                <x-ui::button type="submit" form="menus-form" data-remote-submit>{{ __('content::store_menus.save') }}</x-ui::button>
            </x-slot:footer>
        </x-ui::modal>
    @endif
</x-vendor::layout>
