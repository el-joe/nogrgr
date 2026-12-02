{{--
    Admin › Integrations › AI › Trusted retailers (decision #187): per-country retailer
    domains the AI price finder searches. Server-side table with search + country filter;
    add / edit / delete need integrations.manage.
--}}
@php($canManage = (bool) auth('admin')->user()?->can('integrations.manage'))
<x-layouts.panel surface="admin" :title="__('ai::retailers.title')">
    <x-ui::page-header
        :title="__('ai::retailers.title')"
        :subtitle="__('ai::retailers.subtitle')"
        :breadcrumbs="[__('integrations::admin.title') => route('admin.integrations.show', 'ai'), __('integrations::enums.integration_section.ai') => route('admin.integrations.show', 'ai'), __('ai::retailers.title') => null]"
    >
        <x-slot:actions>
            <x-ui::button variant="secondary" icon="chevron-left" :href="route('admin.integrations.show', 'ai')">{{ __('ai::retailers.back') }}</x-ui::button>
            @if ($canManage)
                <x-ui::button icon="plus" :href="route('admin.ai.retailers.create')">{{ __('ai::retailers.add') }}</x-ui::button>
            @endif
        </x-slot:actions>
    </x-ui::page-header>

    <x-ui::datatable
        id="ai-retailers"
        :url="route('admin.ai.retailers.data')"
        :columns="[
            ['data' => 'name', 'title' => __('ai::retailers.fields.name')],
            ['data' => 'domain', 'title' => __('ai::retailers.fields.domain')],
            ['data' => 'country', 'title' => __('ai::retailers.fields.country'), 'searchable' => false],
            ['data' => 'is_active', 'title' => __('ai::retailers.fields.status'), 'searchable' => false],
            ['data' => 'actions', 'title' => '', 'orderable' => false, 'searchable' => false],
        ]"
        :order="[[2, 'asc']]"
        :empty-title="__('ai::retailers.empty_title')"
        :empty-description="__('ai::retailers.empty_description')"
    >
        <x-slot:filters>
            <x-ui::filters-bar target="ai-retailers" :search-placeholder="__('ai::retailers.search')">
                <x-ui::select name="country_id" :label="__('ai::retailers.fields.country')" label-hidden :options="$countries" :placeholder="__('ai::retailers.fields.country')" allow-clear data-filter :data-filter-label="__('ai::retailers.fields.country')" class="w-56" />
            </x-ui::filters-bar>
        </x-slot:filters>
        @if ($canManage)
            <x-slot:empty>
                <x-ui::button icon="plus" :href="route('admin.ai.retailers.create')">{{ __('ai::retailers.add') }}</x-ui::button>
            </x-slot:empty>
        @endif
    </x-ui::datatable>
</x-layouts.panel>
