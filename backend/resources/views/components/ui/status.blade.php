{{--
    Status pill with the platform mapping (design-specs §3 Badge):
    draft/inactive = neutral · new/featured = brand · paid/delivered/active/healthy = success ·
    pending/processing = warning · cancelled/failed/refunded = danger · shipped/in_transit = info.
    <x-ui::status status="pending" />  (label from ui.status.<status> unless a slot is given)
    Enums drive it directly: a status enum with tone() (one of the tones above) and label()
    uses those instead of the mapping — <x-ui::status :status="$order->status" />.
--}}
@props(['status', 'variant' => 'soft'])
@php
    $key = strtolower(str_replace([' ', '-'], '_', (string) ($status instanceof \BackedEnum ? $status->value : $status)));
    $tone = match (true) {
        in_array($key, ['new', 'featured'], true) => 'brand',
        in_array($key, ['paid', 'delivered', 'active', 'healthy', 'completed', 'approved', 'verified', 'live', 'synced'], true) => 'success',
        in_array($key, ['pending', 'processing', 'pending_review', 'trial', 'degraded', 'test'], true) => 'warning',
        in_array($key, ['cancelled', 'canceled', 'failed', 'refunded', 'rejected', 'suspended', 'out_of_stock', 'down'], true) => 'danger',
        in_array($key, ['shipped', 'in_transit', 'info'], true) => 'info',
        default => 'neutral',
    };
    if (is_object($status) && method_exists($status, 'tone')) {
        $enumTone = $status->tone();
        $enumTone = $enumTone instanceof \BackedEnum ? $enumTone->value : (string) $enumTone;
        $tone = in_array($enumTone, ['neutral', 'brand', 'success', 'warning', 'danger', 'info'], true) ? $enumTone : $tone;
    }
    $translationKey = 'ui.status.'.$key;
    $label = match (true) {
        trim((string) $slot) !== '' => $slot,
        is_object($status) && method_exists($status, 'label') => $status->label(),
        __($translationKey) !== $translationKey => __($translationKey),
        default => \Illuminate\Support\Str::headline($key),
    };
@endphp
<x-ui::badge :tone="$tone" :variant="$variant" :data-status="$key" {{ $attributes }}>{{ $label }}</x-ui::badge>
