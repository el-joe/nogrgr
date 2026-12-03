{{-- Generating (345:12550): overall bar with % + ETA, one row per stage (Done / Running / Queued / Skipped), "Long job — safe to close". --}}
<div class="ads-view" data-ads-view="progress" hidden>
    <div class="ads-progress-card">
        <div class="ads-progress-head">
            <h3 class="ads-step-title">{{ __('ai::ad_studio.studio.progress.title') }}</h3>
            <span class="ads-progress-eta" data-ads-eta aria-live="polite"></span>
        </div>
        <div class="ads-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="{{ __('ai::ad_studio.studio.progress.title') }}" data-ads-overall><span data-ads-overall-fill></span></div>
        <ol class="ads-stages">
            @foreach (['script' => 'aia-file', 'voice' => 'aia-mic', 'images' => 'image', 'render' => 'ad-video', 'mix' => 'aia-music'] as $stage => $icon)
                <li class="ads-stage" data-ads-stage="{{ $stage }}" data-state="queued">
                    <x-ui::icon :name="$icon" :size="22" class="ads-stage-icon" />
                    <div class="ads-stage-copy">
                        <p class="ads-stage-name"><span data-ads-stage-name>{{ __('ai::ad_studio.studio.progress.stages.'.$stage) }}</span><span data-ads-stage-detail></span></p>
                        <span class="ads-bar ads-bar-sm" aria-hidden="true"><span data-ads-stage-fill></span></span>
                    </div>
                    <span class="ads-state" data-ads-stage-state>{{ __('ai::ad_studio.studio.progress.states.queued') }}</span>
                </li>
            @endforeach
        </ol>
        <div class="ads-banner" data-tone="info" role="note">
            <x-ui::icon name="info" :size="20" class="ads-banner-icon" />
            <div class="ads-banner-copy">
                <p class="ads-banner-title">{{ __('ai::ad_studio.studio.progress.safe_title') }}</p>
                <p class="ads-banner-text">{{ __('ai::ad_studio.studio.progress.safe_body') }}</p>
            </div>
        </div>
    </div>
    <div class="ads-banner" data-tone="danger" role="alert" hidden data-ads-failed>
        <x-ui::icon name="alert-triangle" :size="20" class="ads-banner-icon" />
        <div class="ads-banner-copy">
            <p class="ads-banner-title">{{ __('ai::ad_studio.studio.progress.failed_title') }}</p>
            <p class="ads-banner-text" data-ads-failed-text></p>
        </div>
        <div class="ads-banner-actions">
            <x-ui::button variant="secondary" data-ads-edit-failed>{{ __('ai::ad_studio.studio.progress.edit') }}</x-ui::button>
            <x-ui::button icon="refresh" data-ads-retry :loading-text="__('ai::ad_studio.studio.review.generating')">{{ __('ai::ad_studio.studio.progress.retry') }}</x-ui::button>
        </div>
    </div>
</div>
