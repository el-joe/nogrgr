{{-- Client templates of the Ad Studio (cloned by studio.js; no inline script). --}}
<template data-ads-tpl="scene">
    <li class="ads-scene" data-ads-scene>
        <button type="button" class="ads-grip" draggable="true" data-ads-grip><x-ui::icon name="aia-grip" :size="20" /></button>
        <div class="ads-scene-meta">
            <p class="ads-scene-role" data-ads-scene-role></p>
            <p class="ads-muted" data-ads-scene-time></p>
            <div class="ads-scene-move">
                <button type="button" class="ads-icon-btn" data-ads-move="-1" aria-label="{{ __('ai::ad_studio.studio.script.move_up') }}"><x-ui::icon name="arrow-up" :size="16" /></button>
                <button type="button" class="ads-icon-btn" data-ads-move="1" aria-label="{{ __('ai::ad_studio.studio.script.move_down') }}"><x-ui::icon name="arrow-down" :size="16" /></button>
            </div>
        </div>
        <div class="ads-scene-fields">
            <label class="ads-field-label"><span class="ads-label-muted">{{ __('ai::ad_studio.studio.script.voice_line') }}</span><textarea rows="3" maxlength="300" class="ads-input ads-textarea" data-ads-scene-voice></textarea></label>
            <label class="ads-field-label"><span class="ads-label-muted">{{ __('ai::ad_studio.studio.script.on_screen') }}</span><input type="text" maxlength="32" class="ads-input" data-ads-scene-text></label>
        </div>
    </li>
</template>
<template data-ads-tpl="tile">
    <li class="ads-tile" data-ads-tile>
        <label class="ads-tile-box">
            <input type="checkbox" class="ads-tile-check" data-ads-tile-check>
            <span class="ads-tile-order" data-ads-tile-order></span>
            <span class="ads-tile-image"><img src="" alt="" loading="lazy" class="size-full object-contain" data-ads-tile-image></span>
        </label>
        <span class="ads-tile-label" data-ads-tile-label hidden></span>
    </li>
</template>
<template data-ads-tpl="tile-loading">
    <li class="ads-tile" data-state="loading" aria-busy="true">
        <span class="ads-tile-box"><span class="ads-tile-image ads-tile-empty"><x-ui::icon name="sparkles" :size="24" /></span></span>
        <span class="ads-tile-label">{{ __('ai::ad_studio.studio.images.generating') }}</span>
    </li>
</template>
<template data-ads-tpl="track">
    <li class="ads-track" data-ads-track>
        <input type="radio" name="ads_music" class="sr-only" data-ads-track-radio>
        <button type="button" class="ads-play" data-ads-track-play><x-ui::icon name="play" :size="14" class="ads-play-icon" /><x-ui::icon name="aia-pause" :size="16" class="ads-pause-icon" /></button>
        <label class="ads-track-copy" data-ads-track-label>
            <span class="ads-voice-name" data-ads-track-title></span>
            <span class="ads-voice-hint" data-ads-track-hint></span>
        </label>
        <x-ui::icon name="check" :size="18" class="ads-track-check" />
    </li>
</template>
<template data-ads-tpl="ad">
    <li class="ads-ad">
        <button type="button" class="ads-ad-btn" data-ads-open-ad>
            <span class="ads-ad-thumb"><span class="ads-product-tile"><img src="" alt="" loading="lazy" class="size-full object-contain" data-ads-ad-image></span></span>
            <span class="ads-ad-name" data-ads-ad-name></span>
            <span class="ads-muted" data-ads-ad-stamp></span>
            <span class="ads-state" data-ads-ad-state></span>
        </button>
    </li>
</template>
<template data-ads-tpl="version">
    <li class="ads-version">
        <span class="ads-version-num" data-ads-version-num></span>
        <span class="ads-version-label" data-ads-version-label></span>
        <span class="ads-state" data-state="current" hidden data-ads-version-current>{{ __('ai::ad_studio.studio.result.current') }}</span>
        <button type="button" class="ads-link" hidden data-ads-version-restore>{{ __('ai::ad_studio.studio.result.restore') }}</button>
    </li>
</template>
