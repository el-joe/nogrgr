{{--
    Actions column of Vendor › Orders (Figma 12:15270 kebab): view, print invoice and — own-product
    orders only, with orders.manage and a next fulfilment step — update shipping (VEN-021c modal).
    Central-product orders are shipped by the platform (the modal answers 403), so no action there.
--}}
@php
    $staff = auth('vendor')->user();
    $canShip = $order->isOwnProducts()
        && $staff?->can('orders.manage')
        && $order->fulfilment_status->transitions() !== []
        && in_array($order->status->value, ['paid', 'processing', 'shipped'], true);
@endphp
<x-ui::row-actions class="vnd-kebab">
    <x-ui::dropdown-item icon="eye" :href="vendor_route('sales.orders.show', ['order' => $order->uuid])">{{ __('commerce::vendor_orders.view') }}</x-ui::dropdown-item>
    <x-ui::dropdown-item icon="printer" :href="vendor_route('sales.orders.invoice', ['order' => $order->uuid])">{{ __('commerce::vendor_orders.print_invoice') }}</x-ui::dropdown-item>
    @if ($canShip)
        <x-ui::dropdown-item icon="truck" data-remote-modal="vendor-order-modal" :data-url="vendor_route('sales.orders.shipping.form', ['order' => $order->uuid])">{{ __('commerce::vendor_orders.update_shipping') }}</x-ui::dropdown-item>
    @endif
</x-ui::row-actions>
