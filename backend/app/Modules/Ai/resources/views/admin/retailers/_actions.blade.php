@if (auth('admin')->user()?->can('integrations.manage'))
    <div class="flex items-center justify-end gap-1">
        <x-ui::icon-button icon="edit" size="sm" :label="__('ai::retailers.edit_named', ['name' => $retailer->name])" :href="route('admin.ai.retailers.edit', $retailer)" />
        <x-ui::icon-button icon="trash" size="sm" :label="__('ai::retailers.delete_named', ['name' => $retailer->name])"
            :data-confirm="__('ai::retailers.delete_message')" :data-confirm-title="__('ai::retailers.delete_named', ['name' => $retailer->name])" data-confirm-method="DELETE" :data-confirm-url="route('admin.ai.retailers.destroy', $retailer)" />
    </div>
@endif
