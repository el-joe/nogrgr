{{-- Souqify order status pill (1:75734): icon and colours follow the tone. --}}
@props(['tone' => 'info'])
@php($icon = ['success' => 'delivered', 'info' => 'shipped', 'warning' => 'processing', 'danger' => 'cancelled'][$tone] ?? 'shipped')
<span {{ $attributes->class(['sqa-status']) }} data-tone="{{ $tone }}"><span class="sqa-ico sqa-ico-{{ $icon }}" aria-hidden="true"></span>{{ $slot }}</span>
