{{-- Step 3 · Voice-over (345:12032): voice language, speed 0.8–1.2×, voice cards with free samples (one plays at a time), "No voice-over". --}}
@php($voiceLocked = $locked || $available['voice'] !== null)
<section class="ads-step-panel" data-ads-step="3" hidden aria-labelledby="ads-step-3-title">
    <h3 id="ads-step-3-title" class="ads-step-title">{{ __('ai::ad_studio.studio.voice.title') }}</h3>
    <p class="ads-note" data-tone="info" hidden data-ads-image-only>{{ __('ai::ad_studio.studio.image_only') }}</p>
    <div class="ads-options ads-options-2">
        <div class="ads-field-select">
            <x-ui::select name="ads_voice_locale" id="ads-voice-locale" :label="__('ai::ad_studio.studio.voice.language')" :options="$studio['languages']" :selected="$studio['locale']" :search="count($studio['languages']) > 8" :disabled="$voiceLocked" data-ads-voice-locale />
        </div>
        <div class="ads-field-select">
            <x-ui::select name="ads_speed" id="ads-speed" :label="__('ai::ad_studio.studio.voice.speed')" :options="collect($studio['speeds'])->mapWithKeys(fn (string $speed): array => [$speed => __('ai::ad_studio.studio.voice.speed_value', ['speed' => $speed])])->all()" selected="1.0" :search="false" :disabled="$voiceLocked" data-ads-speed />
        </div>
    </div>
    @if ($available['voice'] !== null)
        <p class="ads-note" data-tone="warning" data-ai-unavailable-reason>{{ __('ai::ad_studio.studio.voice.unavailable', ['reason' => $available['voice']]) }}</p>
    @endif
    <fieldset class="ads-voices" @disabled($locked)>
        <legend class="sr-only">{{ __('ai::ad_studio.studio.voice.title') }}</legend>
        @foreach ($studio['voices'] as $index => $voice)
            <div class="ads-voice" data-ads-voice-card="{{ $voice['id'] }}">
                <input type="radio" name="ads_voice" id="ads-voice-{{ $voice['id'] }}" value="{{ $voice['id'] }}" class="sr-only" @checked($index === 0 && $available['voice'] === null) @disabled($voiceLocked) data-ads-voice>
                <button type="button" class="ads-play" data-ads-sample="{{ $voice['id'] }}" aria-label="{{ __('ai::ad_studio.studio.voice.play', ['name' => $voice['name']]) }}" data-label-play="{{ __('ai::ad_studio.studio.voice.play', ['name' => $voice['name']]) }}" data-label-pause="{{ __('ai::ad_studio.studio.voice.pause', ['name' => $voice['name']]) }}" @disabled($voiceLocked)>
                    <x-ui::icon name="play" :size="14" class="ads-play-icon" /><x-ui::icon name="aia-pause" :size="16" class="ads-pause-icon" /><x-ui::spinner :size="16" class="ads-play-spin" />
                </button>
                <label for="ads-voice-{{ $voice['id'] }}" class="ads-voice-copy">
                    <span class="ads-voice-name">{{ $voice['name'] }}</span>
                    <span class="ads-voice-hint">{{ $voice['description'] }}</span>
                </label>
            </div>
        @endforeach
        <div class="ads-voice" data-ads-voice-card="none">
            <input type="radio" name="ads_voice" id="ads-voice-none" value="none" class="sr-only" @checked($available['voice'] !== null) data-ads-voice>
            <span class="ads-play" aria-hidden="true"><x-ui::icon name="play" :size="14" class="ads-play-icon" /></span>
            <label for="ads-voice-none" class="ads-voice-copy">
                <span class="ads-voice-name">{{ __('ai::ad_studio.studio.voice.none') }}</span>
                <span class="ads-voice-hint">{{ __('ai::ad_studio.studio.voice.none_hint') }}</span>
            </label>
        </div>
    </fieldset>
    <p class="ads-engine"><x-ui::icon name="aia-volume" :size="16" class="text-primary" /><span>{{ $studio['voice_engine'] }}</span></p>
</section>
