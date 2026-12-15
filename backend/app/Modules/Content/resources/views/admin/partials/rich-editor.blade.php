{{--
    Rich text field for content bodies (blog posts, pages, FAQ answers): toolbar +
    contenteditable mirrored into a hidden textarea (resources/js/panels/ui/rich-editor.js) with an
    inline link popover. Ctrl/Cmd + B / I / K.
    The server sanitises the HTML (allow-list). Inputs: $name, $label, $value, $dir,
    $required, $errorKey, $minHeight (Tailwind class). $value is printed as HTML: pass it sanitised.
    $name '' = no field of its own: the editor edits a plain textarea (toggleRich()).
--}}
@php
    $id = \App\Shared\Support\Ui::id($name);
    $shortcuts = ['bold' => 'Ctrl+B', 'italic' => 'Ctrl+I', 'link' => 'Ctrl+K'];
    $commands = ['bold' => 'B', 'italic' => 'I', 'h2' => 'H2', 'h3' => 'H3', 'ul' => '•', 'ol' => '1.', 'quote' => '“', 'link' => null, 'clear' => null];
@endphp
<div class="grid gap-1.5" data-field data-rich-editor>
    <span id="{{ $id }}-label" class="text-[13px] font-medium text-ink">{{ $label }}@if ($required ?? false)<span class="text-danger"> *</span>@endif</span>
    <div class="email-editor relative rounded-control border border-line bg-field">
        <div class="flex flex-wrap gap-1 rounded-t-control border-b border-line bg-subtle px-2 py-1.5" role="toolbar" aria-labelledby="{{ $id }}-label">
            @foreach ($commands as $command => $text)
                <button type="button" data-editor-command="{{ $command }}" @if ($command !== 'clear') aria-pressed="false" @endif @class(['rich-editor-btn inline-flex h-7 min-w-7 items-center justify-center rounded-chip px-1.5 text-xs font-medium text-ink-secondary transition-colors hover:bg-surface hover:text-ink', 'font-bold' => $command === 'bold', 'italic font-serif' => $command === 'italic']) title="{{ __('content::admin.common.editor.'.$command) }}{{ isset($shortcuts[$command]) ? ' ('.$shortcuts[$command].')' : '' }}" aria-label="{{ __('content::admin.common.editor.'.$command) }}">@if ($text){{ $text }}@else<x-ui::icon :name="$command === 'link' ? 'link' : 'x'" :size="14" />@endif</button>
            @endforeach
        </div>
        <div class="email-editor-content {{ $minHeight ?? 'min-h-56' }} px-3 py-3 text-sm text-ink outline-none" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="{{ $id }}-label" dir="{{ $dir ?? 'auto' }}" data-editor-area>{!! $value !!}</div>
        <div class="absolute inset-x-2 top-11 z-20 grid gap-2 rounded-control border border-line bg-surface p-3 shadow-lg sm:inset-x-auto sm:start-2 sm:w-96" role="dialog" aria-label="{{ __('content::admin.common.editor.link') }}" data-editor-link hidden>
            <label class="grid gap-1.5">
                <span class="text-[13px] font-medium text-ink">{{ __('content::admin.common.editor.link_prompt') }}</span>
                <input type="text" inputmode="url" dir="ltr" autocomplete="off" spellcheck="false" class="h-9 w-full rounded-control border border-line bg-field px-3 text-sm text-ink outline-none focus:border-brand aria-[invalid=true]:border-danger" placeholder="https://" data-editor-link-input>
            </label>
            <p class="text-xs text-ink-secondary">{{ __('content::admin.common.editor.link_help') }}</p>
            <p class="text-xs text-danger" role="alert" data-editor-link-error hidden>{{ __('content::admin.common.editor.link_invalid') }}</p>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui::button size="sm" type="button" data-editor-link-apply>{{ __('content::admin.common.editor.link_apply') }}</x-ui::button>
                <x-ui::button size="sm" variant="secondary" type="button" data-editor-link-cancel>{{ __('content::admin.common.editor.link_cancel') }}</x-ui::button>
                <x-ui::button size="sm" variant="ghost" type="button" class="ms-auto text-danger" data-editor-link-remove hidden>{{ __('content::admin.common.editor.unlink') }}</x-ui::button>
            </div>
        </div>
    </div>
    <textarea name="{{ $name }}" id="{{ $id }}" hidden data-editor-input>{{ $value }}</textarea>
    <p class="ui-error text-xs text-danger" role="alert" data-error-for="{{ $errorKey }}" hidden></p>
</div>
