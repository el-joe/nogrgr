{{-- Order column of Vendor › Orders (Figma 12:15255): square 34 product thumb (object-contain) + first item name 12; the order number for screen readers / tooltip. --}}
@php $first = $order->items->first(); @endphp
<a href="{{ vendor_route('sales.orders.show', ['order' => $order->uuid]) }}" class="vnd-order-link flex min-w-0 items-center gap-2" title="#{{ $order->number }}">
    @if ($first?->image_url)
        <img src="{{ $first->image_url }}" alt="" width="34" height="34" class="vnd-order-thumb size-[34px] shrink-0 rounded-[6px] bg-media object-contain" loading="lazy" decoding="async">
    @else
        <span class="vnd-order-thumb grid size-[34px] shrink-0 place-items-center rounded-[6px] bg-subtle text-ink-secondary"><x-ui::icon name="box" :size="18" /></span>
    @endif
    <span class="vnd-order-name min-w-0">
        <span class="block max-w-[138px] truncate text-xs text-[var(--vnd-title)]" dir="auto">{{ $first?->name ?? '—' }}@if ($order->items->count() > 1) <span class="text-ink-secondary">+{{ $order->items->count() - 1 }}</span>@endif</span>
        <span class="vnd-order-number text-[11px] text-ink-muted" dir="ltr"><span class="sr-only">{{ __('commerce::vendor_orders.number') }} </span>#{{ $order->number }}</span>
    </span>
</a>
