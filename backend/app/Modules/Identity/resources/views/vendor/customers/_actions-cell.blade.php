{{-- Row actions of VEN-025 (Figma 12:15544 kebab): view; with customers.manage also edit (modal), activate / deactivate and delete. --}}
@php $active = $customer->status === \App\Modules\Identity\Enums\AccountStatus::Active; @endphp
<x-ui::row-actions class="vnd-kebab">
    <x-ui::dropdown-item icon="eye" :href="vendor_route('sales.customers.show', ['customer' => $customer->id])">{{ __('identity::customers.view') }}</x-ui::dropdown-item>
    @if ($canManage)
        <x-ui::dropdown-item icon="edit" data-remote-modal="vendor-customer-modal" :data-url="vendor_route('sales.customers.edit', ['customer' => $customer->id])">{{ __('identity::customers.edit') }}</x-ui::dropdown-item>
        <x-ui::dropdown-item :icon="$active ? 'x-circle' : 'check-circle'" :data-confirm="__($active ? 'identity::customers.deactivate_message' : 'identity::customers.activate_message')" :data-confirm-title="$customer->name" data-confirm-tone="primary" :data-confirm-label="__($active ? 'identity::customers.deactivate' : 'identity::customers.activate')" data-confirm-method="PATCH" :data-confirm-url="vendor_route('sales.customers.toggle-active', ['customer' => $customer->id])">{{ __($active ? 'identity::customers.deactivate' : 'identity::customers.activate') }}</x-ui::dropdown-item>
        <x-ui::dropdown-item icon="trash" tone="danger" :data-confirm="__('identity::customers.delete_message')" :data-confirm-title="__('identity::customers.delete_title', ['name' => $customer->name])" data-confirm-method="DELETE" :data-confirm-url="vendor_route('sales.customers.destroy', ['customer' => $customer->id])">{{ __('identity::customers.delete') }}</x-ui::dropdown-item>
    @endif
</x-ui::row-actions>
