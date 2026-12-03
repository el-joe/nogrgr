{{-- Step 1 · Format (345:11647): format cards, length, ad language, goal, placements. --}}
@php
    $image = $product['image'] ?? null;
    $aspectBox = ['9:16' => 'ads-aspect-9x16', '1:1' => 'ads-aspect-1x1', '16:9' => 'ads-aspect-16x9', '4:5' => 'ads-aspect-4x5'];
    $networkIcon = ['instagram' => 'social-instagram', 'tiktok' => 'social-tiktok', 'youtube' => 'social-youtube', 'facebook' => 'social-facebook', 'snapchat' => 'social-snapchat'];
@endphp
<section class="ads-step-panel" data-ads-step="1" aria-labelledby="ads-step-1-title">
    <h3 id="ads-step-1-title" class="sr-only">{{ __('ai::ad_studio.studio.steps.format') }}</h3>

    @if ($product === null)
        <div class="ads-picker" data-ads-picker>
            <x-ui::select name="ads_product" id="ads-product" :label="__('ai::ad_studio.studio.product.choose')" :placeholder="__('ai::ad_studio.studio.product.placeholder')" :ajax-url="$studio['urls']['products']" :helper="__('ai::ad_studio.studio.product.hint')" :disabled="$locked" data-ads-product-select />
        </div>
    @endif

    <fieldset class="ads-formats" @disabled($locked) data-ads-reveal>
        <legend class="sr-only">{{ __('ai::ad_studio.studio.formats.label') }}</legend>
        @foreach ($studio['formats'] as $index => $format)
            <label class="ads-format">
                <input type="radio" name="ads_format" value="{{ $format['value'] }}|{{ $format['aspect'] }}" class="sr-only" @checked($index === 0) data-ads-format>
                <span class="ads-format-preview">
                    <span class="ads-format-frame {{ $aspectBox[$format['aspect']] }}">
                        <span class="ads-product-tile">
                            @if ($image)
                                <img src="{{ $image }}" alt="" loading="lazy" class="size-full object-contain" data-ads-product-image>
                            @else
                                <x-ui::icon name="image" :size="24" class="text-ink-muted" />
                            @endif
                        </span>
                    </span>
                </span>
                <span class="ads-format-name">
                    <x-ui::icon :name="$format['value'] === 'image' ? 'image' : 'ad-video'" :size="18" class="ads-format-icon" />
                    {{ $format['label'] }}
                </span>
                <span class="ads-format-hint">{{ $format['hint'] }}</span>
            </label>
        @endforeach
    </fieldset>

    <div class="ads-options">
        <fieldset class="ads-field" @disabled($locked) data-ads-length>
            <legend class="ads-label">{{ __('ai::ad_studio.studio.format.length') }}</legend>
            <div class="ads-segmented">
                @foreach ($studio['durations'] as $seconds)
                    <label class="ads-segment">
                        <input type="radio" name="ads_duration" value="{{ $seconds }}" class="sr-only" @checked($seconds === 30) data-ads-duration>
                        <span>{{ __('ai::ad_studio.studio.format.seconds', ['count' => $seconds]) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="ads-field-select">
            <x-ui::select name="ads_locale" id="ads-locale" :label="__('ai::ad_studio.studio.format.language')" :options="$studio['languages']" :selected="$studio['locale']" :search="count($studio['languages']) > 8" :disabled="$locked" data-ads-locale />
        </div>
        <div class="ads-field-select">
            <x-ui::select name="ads_goal" id="ads-goal" :label="__('ai::ad_studio.studio.format.goal')" :options="$studio['goals']" selected="sales" :search="false" :disabled="$locked" data-ads-goal />
        </div>
    </div>

    <fieldset class="ads-field" @disabled($locked)>
        <legend class="ads-label">{{ __('ai::ad_studio.studio.format.placements') }}</legend>
        <div class="ads-chips">
            @foreach ($studio['placements'] as $placement)
                <label class="ads-chip ads-net-chip">
                    <input type="checkbox" name="ads_placements[]" value="{{ $placement['value'] }}" class="sr-only" @checked(in_array($placement['value'], ['instagram', 'tiktok', 'youtube'], true)) data-ads-placement>
                    <span class="ads-net-icon" data-network="{{ $placement['value'] }}"><x-ui::icon :name="$networkIcon[$placement['value']]" :size="14" /></span>
                    <span>{{ $placement['label'] }}</span>
                    <x-ui::icon name="check" :size="16" class="ads-chip-check" />
                </label>
            @endforeach
        </div>
        <p class="ads-error" hidden role="alert" data-ads-placements-error>{{ __('ai::ad_studio.studio.format.placements_required') }}</p>
    </fieldset>
</section>
