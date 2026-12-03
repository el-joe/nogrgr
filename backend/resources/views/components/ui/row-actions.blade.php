{{--
    Row / card actions menu (Figma 33:10558): kebab → 200 wide menu (`width` overrides it,
    e.g. the product card menu 338:10186 is 300). Use inside datatable
    action columns and on cards. The menu floats (position: fixed from the trigger, flips up
    near the viewport bottom, bottom sheet under 640 px) so no card or scroll box clips it —
    panels/ui/dropdown.js.
--}}
@props(['label' => null, 'id' => null, 'width' => 200])
@php
    $id ??= 'ra-'.\Illuminate\Support\Str::random(8);
    $label ??= __('ui.table.row_actions');
@endphp
<x-ui::dropdown align="end" :width="$width" :id="$id" :label="$label" data-dropdown-float {{ $attributes }}>
    <x-slot:trigger>
        <x-ui::icon-button icon="more" :label="$label" size="sm" data-dropdown-trigger aria-haspopup="menu" aria-expanded="false" :aria-controls="$id" />
    </x-slot:trigger>
    {{ $slot }}
</x-ui::dropdown>
