{{-- Step 2 · Script (345:11875): AI scenes (hook → call to action), each a voice-over line + on-screen text (≤ 32), drag to reorder, word budget. --}}
<section class="ads-step-panel" data-ads-step="2" hidden aria-labelledby="ads-step-2-title">
    <div class="ads-step-head">
        <h3 id="ads-step-2-title" class="ads-step-title" data-ads-script-head></h3>
        @if ($available['script'] === null)
            <x-ui::button variant="secondary" icon="refresh" data-ads-regenerate :disabled="$locked" :loading-text="__('ai::ad_studio.studio.script.writing')">{{ __('ai::ad_studio.studio.script.regenerate') }}</x-ui::button>
        @else
            <x-ui::button variant="secondary" icon="refresh" disabled :title="$available['script']" data-ai-unavailable>{{ __('ai::ad_studio.studio.script.regenerate') }}</x-ui::button>
        @endif
    </div>
    @if ($available['script'] !== null)
        <p class="ads-note" data-tone="warning" data-ai-unavailable-reason>{{ __('ai::ad_studio.studio.script.manual_note', ['reason' => $available['script']]) }}</p>
    @endif
    <div class="ads-writing" hidden data-ads-writing aria-live="polite">
        <x-ui::skeleton class="h-28" /><x-ui::skeleton class="h-28" /><x-ui::skeleton class="h-28" />
        <p class="ads-muted">{{ __('ai::ad_studio.studio.script.writing') }}</p>
    </div>
    <ol class="ads-scenes" data-ads-scenes></ol>
    <p class="ads-muted" data-ads-budget aria-live="polite"></p>
</section>
