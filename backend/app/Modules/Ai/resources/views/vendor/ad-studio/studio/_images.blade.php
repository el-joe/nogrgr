{{-- Step 4 · Images (345:12194): product gallery (checkbox + order badge = scene order, drag to reorder), AI scenes ("Generate 2 more"), upload (jpg / png / webp ≤ 10 MB). Always object-contain. --}}
<section class="ads-step-panel" data-ads-step="4" hidden aria-labelledby="ads-step-4-title">
    <div class="ads-step-head">
        <h3 id="ads-step-4-title" class="ads-step-title" data-ads-images-head></h3>
        <label class="ui-btn ui-btn-secondary ui-btn-md h-10 gap-2 px-4 text-sm ads-upload" @if ($locked) aria-disabled="true" @endif>
            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @disabled($locked) data-ads-upload>
            <x-ui::icon name="upload" :size="18" class="ui-btn-icon" />
            <span class="ui-btn-label" data-ads-upload-label>{{ __('ai::ad_studio.studio.images.upload') }}</span>
        </label>
    </div>
    <p class="ads-error" hidden role="alert" data-ads-images-error></p>
    <h4 class="ads-sub">{{ __('ai::ad_studio.studio.images.gallery') }}</h4>
    <ul class="ads-gallery" data-ads-gallery></ul>
    <p class="ads-muted" hidden data-ads-gallery-empty>{{ __('ai::ad_studio.studio.images.gallery_empty') }}</p>

    <div class="ads-step-head">
        <h4 class="ads-sub">{{ __('ai::ad_studio.studio.images.ai') }}</h4>
        @if ($available['images'] === null)
            <x-ui::button variant="secondary" icon="sparkles" data-ads-generate-images :disabled="$locked" :loading-text="__('ai::ad_studio.studio.images.generating')">{{ __('ai::ad_studio.studio.images.generate') }}</x-ui::button>
        @else
            <x-ui::button variant="secondary" icon="sparkles" disabled :title="$available['images']" data-ai-unavailable>{{ __('ai::ad_studio.studio.images.generate') }}</x-ui::button>
        @endif
    </div>
    @if ($available['images'] !== null)
        <p class="ads-note" data-tone="warning" data-ai-unavailable-reason>{{ __('ai::ad_studio.studio.images.ai_unavailable', ['reason' => $available['images']]) }}</p>
    @endif
    <ul class="ads-ai-grid" data-ads-ai></ul>
    <p class="ads-muted" data-ads-ai-empty>{{ __('ai::ad_studio.studio.images.ai_empty') }}</p>
    <p class="ads-muted">{{ __('ai::ad_studio.studio.images.note', ['model' => $studio['image_model']]) }}</p>
</section>
