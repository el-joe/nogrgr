{{-- Step 5 · Music (345:12333): mood chips filter the royalty-free library (CC0, resources/audio/ad-music), preview, "No music", volume under the voice. --}}
<section class="ads-step-panel" data-ads-step="5" hidden aria-labelledby="ads-step-5-title">
    <h3 id="ads-step-5-title" class="ads-step-title">{{ __('ai::ad_studio.studio.music.title') }}</h3>
    <p class="ads-note" data-tone="info" hidden data-ads-image-only>{{ __('ai::ad_studio.studio.image_only') }}</p>
    <fieldset class="ads-chips" @disabled($locked)>
        <legend class="sr-only">{{ __('ai::ad_studio.studio.music.title') }}</legend>
        @foreach ($studio['moods'] as $mood => $label)
            <label class="ads-chip">
                <input type="radio" name="ads_mood" value="{{ $mood }}" class="sr-only" @checked($loop->first) data-ads-mood>
                <span>{{ $label }}</span>
                <x-ui::icon name="check" :size="16" class="ads-chip-check" />
            </label>
        @endforeach
    </fieldset>
    <ul class="ads-tracks" data-ads-tracks></ul>
    <div class="ads-volume">
        <label for="ads-volume" class="ads-label" data-ads-volume-label>{{ __('ai::ad_studio.studio.music.volume', ['percent' => 30]) }}</label>
        <input type="range" id="ads-volume" min="0" max="100" step="5" value="30" class="ads-range" @disabled($locked) data-ads-volume>
    </div>
</section>
