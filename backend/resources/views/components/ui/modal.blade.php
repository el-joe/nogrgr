{{--
    Modal (Figma 32:10353) → Bottom sheet under 640px (32:10414).
    size: sm 400 | md 560 | lg 720 | xl 960 | 2xl 1140 | max min(1200, 92vw) | full (whole viewport).
    Header with close, body padding 24, footer with actions on the inline-end. Esc / scrim
    close it (a dirty form asks first), focus is trapped, page scroll is locked
    (resources/js/panels/ui/overlays.js). Open with data-overlay-open="<id>".
    close-on-success closes it after its data-ajax form succeeds.

    Large modal (vendor TP/Modal — Large 297:39624): size="xl" (or 2xl / full) gets a sticky
    header (+ optional `filters` slot of r38 pills) and a sticky footer (optional `note`
    slot, r8 48 × 200 buttons, primary first) around a scrolling body. Under 640 it is a
    bottom sheet from 64 px (297:39806) with stacked full-width buttons.
--}}
@props(['id', 'title', 'subtitle' => null, 'size' => 'md', 'sheet' => true, 'closeOnSuccess' => false, 'static' => false])
@php
    $width = [
        'sm' => 'max-w-[400px]',
        'md' => 'max-w-[560px]',
        'lg' => 'max-w-[720px]',
        'xl' => 'max-w-[960px]',
        '2xl' => 'max-w-[1140px]',
        'max' => 'max-w-[min(1200px,92vw)]',
        'full' => 'max-w-none',
    ][$size] ?? 'max-w-[560px]';
    $large = in_array($size, ['xl', '2xl', 'max', 'full'], true);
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
