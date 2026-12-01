{{--
    Form actions bar: buttons on the inline end (primary last in the DOM, shown first on the
    vendor surface). Sticky to the bottom of the viewport on phones; `note` slot on the start.
--}}
<div {{ $attributes->class(['ui-form-actions flex flex-wrap items-center justify-end gap-3']) }}>
    @isset($note)
        <p class="me-auto text-sm text-ink-muted">{{ $note }}</p>
    @endisset
    {{ $slot }}
</div>
