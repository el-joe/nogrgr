{{--
    Requests hub tabs (pill row, swipeable): Product requests · Manufacturing · Brand requests
    (unread reply counts) · Store changes (pending count). Hidden when only one tab is open
    to the staff member. $tabs from VendorRequestService::tabs(), $active = tab key.
--}}
@php
    $items = collect($tabs)->map(static fn (array $tab): array => array_filter(['label' => $tab['label'], 'href' => $tab['href'], 'count' => ($tab['count'] ?? 0) > 0 ? $tab['count'] : null], static fn ($value): bool => $value !== null))->all();
@endphp
@if (count($items) > 1)
    <x-ui::tabs id="vendor-requests-tabs" variant="pill" :active="$active" :label="__('catalog::vendor_requests.title')" :items="$items" data-reveal="fade-up" />
@endif
