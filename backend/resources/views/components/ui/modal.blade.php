{{--
    Modal (Figma 32:10353) → Bottom sheet under 640px (32:10414).
    Every panel modal is large (client decision #207): min(1200px, 92vw) wide, sticky header
    (+ optional `filters` slot of r38 pills) and sticky footer (optional `note` slot) around
    a scrolling body; under 640 px a full-screen sheet with stacked full-width buttons.
    Plain form fields inside a single-column grid form pair up two per row on wide screens
    (panels/base.css "Large modal forms"). size="full" = whole viewport; size="compact" =
    the old 560 px dialog, kept for one-sentence yes / no questions only (the shared confirm,
    #ui-confirm, is its own component). Legacy sm / md / lg / xl / 2xl / max all mean large.
    Esc / scrim close it (a dirty form asks first), focus is trapped, page scroll is locked
    (resources/js/panels/ui/overlays.js). Open with data-overlay-open="<id>".
    close-on-success closes it after its data-ajax form succeeds.
--}}
@props(['id', 'title', 'subtitle' => null, 'size' => 'large', 'sheet' => true, 'closeOnSuccess' => false, 'static' => false])
@php
    $width = match ($size) {
        'full' => 'max-w-none',
        'compact' => 'max-w-[560px]',
        default => 'max-w-[min(1200px,92vw)]',
    };
    $large = $size !== 'compact';
@endphp
<div
    id="{{ $id }}"
    class="ui-overlay"
    data-overlay
    @if ($sheet) data-sheet @endif
    @if ($closeOnSuccess) data-close-on-success @endif
    @if ($static) data-static @endif
    data-size="{{ $size }}"
    @if ($large) data-large @endif
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $id }}-title"
    @if ($subtitle) aria-describedby="{{ $id }}-subtitle" @endif
    aria-hidden="true"
    inert
>
    <div class="ui-overlay-scrim"></div>
    <div {{ $attributes->class(['ui-overlay-panel', $width, 'ui-modal-large' => $large]) }}>
        <div class="ui-sheet-grabber mx-auto mt-2 h-1 w-10 rounded-full bg-line-strong" data-sheet-handle aria-hidden="true"></div>
        <header class="ui-modal-header flex items-start gap-4 border-b border-line px-6 py-5" data-sheet-handle>
            <div class="min-w-0 flex-1">
                <h2 id="{{ $id }}-title" class="ui-modal-title text-xl font-semibold leading-7 text-ink">{{ $title }}</h2>
                @if ($subtitle)
                    <p id="{{ $id }}-subtitle" class="ui-modal-subtitle mt-0.5 text-[13px] text-ink-secondary">{{ $subtitle }}</p>
                @endif
            </div>
            <x-ui::icon-button icon="x" :label="__('ui.close')" size="sm" class="ui-modal-close" data-overlay-close />
        </header>
        @isset($filters)
            <div class="ui-modal-filters flex gap-2 overflow-x-auto px-6 pb-4">{{ $filters }}</div>
        @endisset
        <div class="ui-modal-body min-h-0 flex-1 overflow-y-auto p-6">
            {{ $slot }}
        </div>
        @isset($footer)
            <footer class="ui-modal-footer flex items-center justify-end gap-3 rounded-b-card border-t border-line bg-subtle px-6 py-4">
                @isset($note)
                    <p class="ui-modal-note min-w-0 flex-1 text-sm text-ink-muted">{{ $note }}</p>
                @endisset
                {{ $footer }}
            </footer>
        @endisset
    </div>
</div>
