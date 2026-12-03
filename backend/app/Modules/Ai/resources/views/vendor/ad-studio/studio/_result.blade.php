{{-- Result (345:12658): 9:16 player (play / pause, scrub, time, mute; Space / ← / →), Download, Share, Edit & re-render, Also export, Versions with Restore. --}}
<div class="ads-view" data-ads-view="result" hidden>
    <div class="ads-result">
        <div class="ads-player-wrap">
            <div class="ads-player ads-aspect-9x16" data-ads-player tabindex="0" role="group" aria-label="{{ __('ai::ad_studio.studio.result.player') }}">
                <video playsinline preload="metadata" class="ads-video" data-ads-video></video>
                <div class="ads-slides" hidden data-ads-slides></div>
                <div class="ads-controls" dir="ltr" data-ads-controls>
                    <button type="button" class="ads-ctl-play" data-ads-play aria-label="{{ __('ai::ad_studio.studio.result.play') }}" data-label-play="{{ __('ai::ad_studio.studio.result.play') }}" data-label-pause="{{ __('ai::ad_studio.studio.result.pause') }}">
                        <x-ui::icon name="play" :size="14" class="ads-play-icon" /><x-ui::icon name="aia-pause" :size="16" class="ads-pause-icon" />
                    </button>
                    <input type="range" class="ads-seek" min="0" max="1000" step="1" value="0" aria-label="{{ __('ai::ad_studio.studio.result.seek') }}" data-ads-seek>
                    <span class="ads-time" data-ads-time>0:00 / 0:00</span>
                    <button type="button" class="ads-ctl-mute" data-ads-mute aria-label="{{ __('ai::ad_studio.studio.result.mute') }}" data-label-mute="{{ __('ai::ad_studio.studio.result.mute') }}" data-label-unmute="{{ __('ai::ad_studio.studio.result.unmute') }}">
                        <x-ui::icon name="aia-volume" :size="16" />
                    </button>
                </div>
            </div>
        </div>
        <div class="ads-result-side">
            <div class="ads-banner" data-tone="success" role="status">
                <x-ui::icon name="check" :size="20" class="ads-banner-icon" />
                <div class="ads-banner-copy">
                    <p class="ads-banner-title">{{ __('ai::ad_studio.studio.result.ready') }}</p>
                    <p class="ads-banner-text" data-ads-result-meta></p>
                </div>
            </div>
            <div class="ads-result-actions">
                <x-ui::button size="lg" icon="download" href="#" data-ads-download>{{ __('ai::ad_studio.studio.result.download') }}</x-ui::button>
                <div class="ads-share">
                    <x-ui::button variant="secondary" size="lg" icon="aia-share" data-ads-share aria-expanded="false" aria-controls="ads-share-pop">{{ __('ai::ad_studio.studio.result.share') }}</x-ui::button>
                    <div class="ads-share-pop" id="ads-share-pop" hidden data-ads-share-pop role="menu" aria-label="{{ __('ai::ad_studio.studio.result.share_title') }}">
                        <a role="menuitem" target="_blank" rel="noopener" data-ads-share-to="whatsapp"><x-ui::icon name="social-whatsapp" :size="18" />WhatsApp</a>
                        <a role="menuitem" target="_blank" rel="noopener" data-ads-share-to="facebook"><x-ui::icon name="social-facebook" :size="18" />Facebook</a>
                        <a role="menuitem" target="_blank" rel="noopener" data-ads-share-to="x"><x-ui::icon name="social-x" :size="18" />X</a>
                        <a role="menuitem" target="_blank" rel="noopener" data-ads-share-to="telegram"><x-ui::icon name="social-telegram" :size="18" />Telegram</a>
                        <button type="button" role="menuitem" data-ads-copy-link><x-ui::icon name="copy" :size="18" />{{ __('ai::ad_studio.studio.result.copy_link') }}</button>
                    </div>
                </div>
                @if ($canManage)
                    <x-ui::button variant="secondary" size="lg" icon="aia-edit" data-ads-rerender :disabled="$disabled">{{ __('ai::ad_studio.studio.result.edit') }}</x-ui::button>
                @endif
            </div>
            <div class="grid gap-2" data-ads-exports-wrap>
                <h4 class="ads-sub">{{ __('ai::ad_studio.studio.result.also') }}</h4>
                <div class="ads-chips" data-ads-exports></div>
            </div>
            <div class="grid gap-2" data-ads-versions-wrap hidden>
                <h4 class="ads-sub">{{ __('ai::ad_studio.studio.result.versions') }}</h4>
                <ul class="ads-versions" data-ads-versions></ul>
            </div>
        </div>
    </div>
</div>
