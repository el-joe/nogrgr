{{--
    "Generate social media posts" modal body (approved design 341:10698 — results 341:10970,
    empty 341:11284, running 341:11495, disabled 341:11658, history 341:11805; decision #218).
    Settings column (networks, tone, language, image option, switches, provider + quota line,
    Generate posts) beside the results (one card per network, language tabs, copy caption /
    hashtags, download image, regenerate). Generate queues ONE job (existing ai-social route)
    and the body polls the saved posts; closing is allowed — the run lands in History and
    the bell + mail say when it is done. Behaviour: product-actions/social.js.
    Data: $product, $header (ProductActionsPresenter::header), $tool (::social).
--}}
@php
    $locked = $tool['unavailable'] !== null || ($tool['quota']['reached'] ?? false);
    $languages = $tool['languages'];
    $quota = $tool['quota'];
    $platformIcon = ['facebook' => 'social-facebook', 'instagram' => 'social-instagram', 'x' => 'sh-x', 'tiktok' => 'social-tiktok', 'snapchat' => 'social-snapchat', 'linkedin' => 'social-linkedin', 'pinterest' => 'social-pinterest', 'telegram' => 'social-telegram'];
    $reason = $tool['unavailable'] ?? (($quota['reached'] ?? false) ? __('ai::tools.quota.reached_social', ['max' => (int) $quota['max'], 'left' => 0, 'date' => \Illuminate\Support\Carbon::parse($quota['resets_at'])->translatedFormat('j M Y')]) : null);
@endphp
<div class="pa-root" data-pa-social
    data-modal-title="{{ __('ai::actions.social.title') }}"
    data-modal-subtitle="{{ "\u{2068}".\Illuminate\Support\Str::limit($header['name'], 80)."\u{2069}" }} · {{ __('ai::actions.social.subtitle') }}"
    data-index-url="{{ $tool['urls']['index'] }}"
    data-generate-url="{{ $tool['urls']['generate'] }}"
    data-cancel-url="{{ $tool['urls']['cancel'] }}"
    data-poll-ms="3000"
    @if ($locked) data-locked @endif>
    @include('ai::vendor.product-actions._tabs', ['first' => __('ai::actions.social.tab'), 'count' => $tool['history_count']])

    <div class="grid gap-5" data-pa-panel="main">
        @if ($reason !== null)
            <div class="pa-banner" data-tone="warning" role="note">
                <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <p class="pa-banner-title">{{ __('ai::actions.social.disabled_title') }}</p>
                    <p class="pa-banner-text" data-ai-unavailable-reason>{{ $reason }}</p>
                </div>
                @if (Route::has('vendor.finance.subscription') && auth('vendor')->user()?->can('finance.subscription.view'))
                    <a class="pa-outline-btn pa-outline-btn-sm shrink-0" href="{{ vendor_route('finance.subscription') }}">{{ __('ai::actions.see_plans') }}</a>
                @endif
            </div>
        @endif

        <div class="pa-split">
            {{-- Settings --}}
            <form class="pa-settings" data-social-form novalidate>
                @include('ai::vendor.product-actions._product')

                <fieldset class="grid gap-2.5" @disabled($locked)>
                    <legend class="pa-label-row"><span class="pa-label">{{ __('ai::actions.social.networks') }}</span><span class="pa-muted" data-network-count data-template="{{ __('ai::actions.social.selected', ['count' => '__COUNT__']) }}"></span></legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($tool['platforms'] as $value => $label)
                            <label class="pa-net-chip">
                                <input type="checkbox" name="platforms[]" value="{{ $value }}" class="sr-only" @checked(in_array($value, ['instagram', 'facebook', 'x'], true)) data-network>
                                <span class="pa-net-icon" data-network-brand="{{ $value }}"><x-ui::icon :name="$platformIcon[$value] ?? 'share'" :size="14" /></span>
                                <span>{{ $label }}</span>
                                <x-ui::icon name="check" :size="16" class="pa-net-check" />
                            </label>
                        @endforeach
                    </div>
                    <p class="pa-error" hidden data-network-error role="alert">{{ __('ai::actions.social.pick_network') }}</p>
                </fieldset>

                <label class="grid gap-1.5">
                    <span class="pa-label-soft">{{ __('ai::actions.social.tone') }}</span>
                    <select name="tone" class="ui-control pa-select" @disabled($locked) data-native>
                        @foreach ($tool['tones'] as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="grid gap-1.5">
                    <span class="pa-label-soft">{{ __('ai::actions.social.language') }}</span>
                    <select name="language" class="ui-control pa-select" @disabled($locked) data-native data-language-select>
                        <option value="*">{{ __('ai::actions.social.all_languages', ['languages' => implode(', ', $languages)]) }}</option>
                        @foreach ($languages as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>

                <fieldset class="grid gap-2" @disabled($locked)>
                    <legend class="pa-label mb-2">{{ __('ai::actions.social.image') }}</legend>
                    <div class="pa-segment" role="radiogroup">
                        <label class="pa-segment-item" @if ($tool['image_unavailable']) title="{{ $tool['image_unavailable'] }}" @endif>
                            <input type="radio" name="image_mode" value="ai" class="sr-only" @checked($tool['image_unavailable'] === null) @disabled($tool['image_unavailable'] !== null)>
                            <x-ui::icon name="image" :size="18" /><span>{{ __('ai::actions.social.with_image') }}</span>
                        </label>
                        <label class="pa-segment-item">
                            <input type="radio" name="image_mode" value="none" class="sr-only" @checked($tool['image_unavailable'] !== null)>
                            <x-ui::icon name="file" :size="18" /><span>{{ __('ai::actions.social.captions_only') }}</span>
                        </label>
                    </div>
                    @if ($tool['image_unavailable'] !== null && $tool['unavailable'] === null)
                        @include('ai::partials.unavailable', ['reason' => __('ai::actions.social.image_unavailable')])
                    @endif
                </fieldset>

                <div class="grid gap-3">
                    <x-ui::switch name="use_reference" :label="__('ai::actions.social.use_reference')" :checked="true" :disabled="$locked" />
                    <x-ui::switch name="hashtags" :label="__('ai::actions.social.hashtags')" :checked="true" :disabled="$locked" />
                </div>

                <p class="pa-quota">
                    <x-ui::icon name="zap" :size="18" class="shrink-0 text-primary" />
                    <span data-quota-line>{{ collect([$tool['provider'], $quota['label'] ?? null])->filter()->implode(' · ') }}</span>
                </p>

                <button type="submit" class="pa-generate" @disabled($locked) @if ($reason) title="{{ $reason }}" @endif data-social-generate data-label="{{ __('ai::actions.social.generate') }}" data-running="{{ __('ai::actions.social.generating', ['percent' => '__PERCENT__']) }}">
                    <x-ui::icon name="sparkles" :size="22" /><span data-generate-label>{{ __('ai::actions.social.generate') }}</span>
                </button>
            </form>

            {{-- Results --}}
            <section class="pa-results" aria-live="polite">
                <div class="grid gap-3" data-social-state="loading"><x-ui::skeleton class="h-40" /><x-ui::skeleton class="h-40" /></div>

                <div class="pa-state-card" hidden data-social-state="{{ $locked ? 'locked' : 'empty' }}">
                    <span class="pa-state-icon"><x-ui::icon :name="$locked ? 'lock' : 'sparkles'" :size="24" /></span>
                    <p class="pa-state-title">{{ $locked ? __('ai::actions.social.locked_title') : __('ai::actions.social.empty_title') }}</p>
                    <p class="pa-state-text">{{ $locked ? __('ai::actions.social.locked_text') : __('ai::actions.social.empty_text') }}</p>
                </div>

                <div class="pa-running" hidden data-social-state="running">
                    <div class="flex items-center justify-between gap-3">
                        <p class="pa-running-title" data-running-title data-template="{{ __('ai::actions.social.running_title', ['count' => '__COUNT__']) }}"></p>
                        <span class="pa-running-percent" dir="ltr" data-running-percent></span>
                    </div>
                    <progress class="pa-progress" max="100" value="5" data-running-bar></progress>
                    <ul class="grid gap-3" data-running-rows></ul>
                    <div class="pa-banner" data-tone="info">
                        <x-ui::icon name="info" :size="20" class="pa-banner-icon" />
                        <div class="grid gap-0.5">
                            <p class="pa-banner-title">{{ __('ai::actions.close_hint_title') }}</p>
                            <p class="pa-banner-text">{{ __('ai::actions.social.close_hint') }}</p>
                        </div>
                    </div>
                </div>

                <div class="grid gap-4" hidden data-social-state="results">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="grid gap-0.5">
                            <h3 class="pa-h3">{{ __('ai::actions.social.results') }}</h3>
                            <p class="pa-muted" data-results-meta data-template="{{ __('ai::actions.social.results_meta', ['count' => '__COUNT__', 'age' => '__AGE__']) }}"></p>
                        </div>
                        @unless ($locked)
                            <button type="button" class="pa-outline-btn" data-social-regenerate-all><x-ui::icon name="refresh" :size="20" />{{ __('ai::actions.social.regenerate_all') }}</button>
                        @endunless
                    </div>
                    <div class="pa-tabs pa-tabs-sm" role="tablist" data-language-tabs></div>
                    <div class="grid gap-4" data-social-cards></div>
                </div>

                <template data-language-tab>
                    <button type="button" class="pa-tab" role="tab" aria-selected="false"></button>
                </template>
                <template data-running-row>
                    <li class="pa-running-row">
                        <span class="pa-net-icon pa-net-icon-lg" data-row-icon></span>
                        <span class="grid min-w-0 flex-1 gap-2">
                            <span class="pa-running-row-title" data-row-title></span>
                            <progress class="pa-progress pa-progress-sm" max="100" value="5" data-row-bar></progress>
                        </span>
                        <span class="pa-chip" data-row-chip></span>
                    </li>
                </template>
                <template data-social-card>
                    <article class="pa-post" data-post>
                        <header class="flex flex-wrap items-center gap-2.5">
                            <span class="pa-net-icon pa-net-icon-lg" data-post-icon></span>
                            <span class="pa-post-network" data-post-network></span>
                            <span class="pa-chip" data-post-chip></span>
                            <span class="pa-muted ms-auto" dir="ltr" data-post-count></span>
                        </header>
                        <p class="pa-post-error" hidden data-post-error role="alert"></p>
                        <div class="pa-post-body" data-post-body>
                            <figure class="pa-post-media" hidden data-post-media>
                                <img alt="" loading="lazy" decoding="async" data-post-image>
                                <figcaption class="pa-muted" data-post-image-label>{{ __('ai::actions.social.ai_image') }}</figcaption>
                            </figure>
                            <div class="grid min-w-0 content-start gap-2">
                                <p class="pa-post-caption" data-post-caption></p>
                                <p class="pa-post-tags" data-post-tags></p>
                                <p class="pa-post-warn" hidden data-post-image-error></p>
                            </div>
                        </div>
                        <footer class="flex flex-wrap gap-2">
                            <button type="button" class="pa-small-btn" data-post-copy="caption"><x-ui::icon name="copy" :size="16" />{{ __('ai::actions.social.copy_caption') }}</button>
                            <button type="button" class="pa-small-btn" data-post-copy="tags"><x-ui::icon name="copy" :size="16" />{{ __('ai::actions.social.copy_hashtags') }}</button>
                            <a class="pa-small-btn" download hidden data-post-download><x-ui::icon name="download" :size="16" />{{ __('ai::actions.social.download_image') }}</a>
                            @unless ($locked)
                                <button type="button" class="pa-small-btn" data-post-regenerate><x-ui::icon name="refresh" :size="16" /><span data-regenerate-label>{{ __('ai::actions.social.regenerate') }}</span></button>
                            @endunless
                        </footer>
                    </article>
                </template>
                <span hidden data-social-texts
                    data-ready="{{ __('ai::actions.status.ready') }}"
                    data-failed="{{ __('ai::actions.status.failed') }}"
                    data-retry="{{ __('ai::actions.retry') }}"
                    data-running="{{ __('ai::actions.status.running') }}"
                    data-queued="{{ __('ai::actions.status.queued') }}"
                    data-copied="{{ __('ai::actions.copied') }}"
                    data-copy-failed="{{ __('ai::actions.copy_failed') }}"
                    data-step-writing="{{ __('ai::actions.social.step_writing') }}"
                    data-step-image="{{ __('ai::actions.social.step_image') }}"
                    data-step-queued="{{ __('ai::actions.social.step_queued') }}"
                    data-generic="{{ __('ai::tools.errors.generic') }}"
                    data-trash="{{ \App\Shared\Support\Icon::svg('trash', 18) }}"
                    data-icons="{{ json_encode(collect($platformIcon)->map(fn (string $icon): string => \App\Shared\Support\Icon::svg($icon, 14))->all(), JSON_UNESCAPED_SLASHES) }}"
                    data-icons-lg="{{ json_encode(collect($platformIcon)->map(fn (string $icon): string => \App\Shared\Support\Icon::svg($icon, 16))->all(), JSON_UNESCAPED_SLASHES) }}"></span>
            </section>
        </div>
    </div>

    @include('ai::vendor.product-actions._history', ['kind' => 'social', 'url' => $tool['urls']['history'], 'days' => $tool['history_days']])

    <template data-modal-note>{{ __('ai::actions.social.footer_note') }}</template>
    <template data-modal-footer>
        <x-ui::button hidden data-overlay-close data-run-background>{{ __('ai::actions.run_background') }}</x-ui::button>
        <x-ui::button variant="secondary" hidden data-run-cancel data-confirm-text="{{ __('ai::actions.cancel_confirm') }}">{{ __('ai::actions.cancel_job') }}</x-ui::button>
        <x-ui::button variant="secondary" data-overlay-close data-run-close>{{ __('ai::actions.close') }}</x-ui::button>
    </template>
</div>
