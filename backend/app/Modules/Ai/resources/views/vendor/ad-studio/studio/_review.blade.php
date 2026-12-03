{{-- Step 6 · Review & generate (345:12436): info banner with the cost, one row per step with Edit. --}}
<section class="ads-step-panel" data-ads-step="6" hidden aria-labelledby="ads-step-6-title">
    <h3 id="ads-step-6-title" class="sr-only">{{ __('ai::ad_studio.studio.steps.generate') }}</h3>
    <div class="ads-banner" data-tone="info" role="note">
        <x-ui::icon name="info" :size="20" class="ads-banner-icon" />
        <div class="ads-banner-copy">
            <p class="ads-banner-title">{{ __('ai::ad_studio.studio.review.ready_title') }}</p>
            <p class="ads-banner-text" data-ads-review-cost></p>
        </div>
    </div>
    <dl class="ads-review">
        @foreach (['format' => 1, 'script' => 2, 'voice' => 3, 'images' => 4, 'music' => 5] as $row => $step)
            <div class="ads-review-row" data-ads-review-row="{{ $row }}">
                <dt>{{ __('ai::ad_studio.studio.steps.'.$row) }}</dt>
                <dd data-ads-review="{{ $row }}">—</dd>
                <button type="button" class="ads-link" data-ads-goto="{{ $step }}" aria-label="{{ __('ai::ad_studio.studio.review.edit_step', ['step' => __('ai::ad_studio.studio.steps.'.$row)]) }}">{{ __('ai::ad_studio.studio.review.edit') }}</button>
            </div>
        @endforeach
    </dl>
    <p class="ads-error" hidden role="alert" data-ads-generate-error></p>
</section>
