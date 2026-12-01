{{--
    Form layout. Wraps fields in an AJAX form (data-ajax, resources/js/core/ajax-forms.js)
    and validates each field on blur (data-validate-blur, resources/js/panels/ui/fields.js).
    Children: x-ui::form-section (two columns on desktop, one on phone) and x-ui::form-actions
    (sticky at the bottom on phone). width="narrow" keeps Figma's narrow forms at the inline start.
    <x-ui::form :action="vendor_route('…')" method="PUT">…</x-ui::form>
--}}
@props(['action', 'method' => 'POST', 'ajax' => true, 'width' => null, 'files' => false])
@php
    $verb = strtoupper($method);
@endphp
<form
    method="{{ $verb === 'GET' ? 'GET' : 'POST' }}"
    action="{{ $action }}"
    @if ($ajax) data-ajax @endif
    data-validate-blur
    novalidate
    @if ($files) enctype="multipart/form-data" @endif
    {{ $attributes->class(['ui-form grid gap-6', 'max-w-[720px]' => $width === 'narrow']) }}
>
    @if ($verb !== 'GET')
        @csrf
    @endif
    @if (! in_array($verb, ['GET', 'POST'], true))
        @method($verb)
    @endif
    {{ $slot }}
</form>
