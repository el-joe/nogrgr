{{--
    Admin › Integrations › AI › Trusted retailers › add / edit (decision #187).
--}}
@php
    /** @var \App\Modules\Ai\Models\TrustedRetailer|null $retailer */
    $editing = $retailer !== null;
    $title = $editing ? __('ai::retailers.edit_named', ['name' => $retailer->name]) : __('ai::retailers.add');
@endphp
<x-layouts.panel surface="admin" :title="$title">
    <x-ui::page-header :title="$title" :subtitle="__('ai::retailers.form_subtitle')"
        :breadcrumbs="[__('integrations::admin.title') => route('admin.integrations.show', 'ai'), __('ai::retailers.title') => route('admin.ai.retailers.index'), $title => null]" />

    <form method="POST" action="{{ $editing ? route('admin.ai.retailers.update', $retailer) : route('admin.ai.retailers.store') }}" data-ajax novalidate class="grid max-w-3xl gap-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        <x-ui::card>
            <div class="grid gap-5 md:grid-cols-2">
                <x-ui::select name="country_id" :label="__('ai::retailers.fields.country')" :options="$countries" :selected="$retailer?->country_id" :placeholder="__('ai::retailers.fields.country')" required />
                <x-ui::input name="name" :label="__('ai::retailers.fields.name')" :value="$retailer?->name" required maxlength="120" />
                <x-ui::input name="domain" :label="__('ai::retailers.fields.domain')" :value="$retailer?->domain" :helper="__('ai::retailers.domain_help')" required dir="ltr" maxlength="190" class="md:col-span-2" />
            </div>
            <div class="mt-5">
                <x-ui::switch name="is_active" :label="__('ai::retailers.fields.active')" :description="__('ai::retailers.active_help')" :checked="$retailer?->is_active ?? true" />
            </div>
        </x-ui::card>
        <div class="flex flex-wrap justify-end gap-3">
            <x-ui::button variant="secondary" :href="route('admin.ai.retailers.index')">{{ __('ui.cancel') }}</x-ui::button>
            <x-ui::button type="submit" icon="check">{{ __('ai::retailers.save') }}</x-ui::button>
        </div>
    </form>
</x-layouts.panel>
