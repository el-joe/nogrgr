{{--
    "Translate" modal body of one product (approved design 346:12493 — preview 346:12667,
    setup 346:12927, running 346:13014, applied 346:13148, disabled 346:13295; decision #218).
    Source language (ar / en, store default first) · Translate into = the store's other
    languages with their state chip (Translated · date / Outdated · source changed / Not
    translated) · field groups with per-language coverage dots · Overwrite manual edits /
    Keep brand terms as-is. Translate runs the existing preview route once per language
    (per-language progress, nothing saved) → side-by-side preview with Changed / New / Same
    chips, editable → Apply (existing apply route, only the ticked fields; central products
    write store overrides only, #65). Disabled with the reason when the store has no other
    language ("no extra languages") or the AI text provider cannot run (#187).
    Behaviour: product-actions/translate.js. Data: $product, $header, $tool (::translate).
--}}
@php
    $targets = $tool['targets'];
    $overview = $tool['overview'];
    $noLanguages = $targets === [];
    $reason = $tool['unavailable'];
    $locked = $noLanguages || $reason !== null;
    $statusTone = ['translated' => 'success', 'outdated' => 'warning', 'partial' => 'warning', 'none' => 'neutral'];
    $groupLabel = fn (string $group): string => __('ai::actions.translate.groups.'.$group);
@endphp
<div class="pa-root" data-pa-translate
    data-modal-title="{{ __('ai::actions.translate.title') }}"
    data-modal-subtitle="{{ "\u{2068}".\Illuminate\Support\Str::limit($header['name'], 80)."\u{2069}" }} · {{ __('ai::actions.translate.subtitle') }}"
    data-preview-url="{{ $tool['urls']['preview'] }}"
    data-apply-url="{{ $tool['urls']['apply'] }}"
    data-max="{{ json_encode(\App\Modules\Ai\Services\Product\ProductAiTranslationService::MAX_LENGTH) }}"
    data-groups="{{ json_encode(\App\Modules\Ai\Services\Product\ProductAiTranslationService::GROUPS) }}"
    data-group-labels="{{ json_encode(collect($tool['groups'])->mapWithKeys(fn ($group) => [$group => $groupLabel($group)])->all(), JSON_UNESCAPED_UNICODE) }}"
    data-languages="{{ json_encode($tool['languages'], JSON_UNESCAPED_UNICODE) }}"
    @if ($locked) data-locked @endif>

    <div class="grid gap-5" data-pa-panel="main">
        @if ($noLanguages)
            <div class="pa-banner" data-tone="warning" role="note">
                <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <p class="pa-banner-title">{{ count($tool['languages']) > 1 ? __('ai::actions.translate.core_only_title') : __('ai::actions.translate.no_languages_title') }}</p>
                    <p class="pa-banner-text" data-ai-unavailable-reason>{{ count($tool['languages']) > 1 ? __('ai::actions.translate.core_only_text') : __('ai::actions.translate.no_languages_text') }}</p>
                </div>
                @if ($tool['can_settings'])
                    <a class="pa-outline-btn pa-outline-btn-sm shrink-0" href="{{ vendor_route('settings.languages.index') }}">{{ __('ai::actions.translate.open_settings') }}</a>
                @endif
            </div>
        @elseif ($reason !== null)
            <div class="pa-banner" data-tone="warning" role="note">
                <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <p class="pa-banner-title">{{ __('ai::actions.translate.disabled_title') }}</p>
                    <p class="pa-banner-text" data-ai-unavailable-reason>{{ $reason }}</p>
                </div>
            </div>
        @endif

        @include('ai::vendor.product-actions._product')

        <form class="pa-tr-setup" data-translate-form novalidate>
            <fieldset class="pa-panel-box" @disabled($locked)>
                <label class="grid gap-1.5">
                    <span class="pa-label-soft">{{ __('ai::actions.translate.source') }}</span>
                    <select name="source" class="ui-control pa-select" data-native data-translate-source>
                        @foreach ($tool['sources'] as $code => $name)
                            <option value="{{ $code }}" @selected($code === $tool['source'])>{{ $code === $tool['source'] ? __('ai::actions.translate.store_default', ['language' => $name]) : $name }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="pa-label mt-2">{{ __('ai::actions.translate.into') }}</p>
                @forelse ($targets as $code => $name)
                    @php
                        $state = $overview['languages'][$code] ?? ['status' => 'none', 'date' => null];
                    @endphp
                    <label class="pa-check-row">
                        <input type="checkbox" name="locales[]" value="{{ $code }}" class="ui-checkbox" @checked($state['status'] !== 'translated') data-translate-locale>
                        <span class="flex-1 font-medium">{{ $name }}</span>
                        <span class="pa-chip" data-tone="{{ $statusTone[$state['status']] }}" data-locale-chip="{{ $code }}">{{ __('ai::actions.translate.status.'.$state['status'], ['date' => $state['date'] ?? '']) }}</span>
                    </label>
                @empty
                    <p class="pa-muted">{{ __('ai::actions.translate.no_targets') }}</p>
                @endforelse
                <p class="pa-error" hidden role="alert" data-locale-error>{{ __('ai::actions.translate.pick_language') }}</p>
            </fieldset>

            <fieldset class="pa-panel-box" @disabled($locked) aria-labelledby="pa-tr-fields">
                <p class="pa-label" id="pa-tr-fields">{{ __('ai::actions.translate.fields') }}</p>
                @foreach ($tool['groups'] as $group)
                    @php
                        $covered = $overview['coverage'][$group] ?? null;
                    @endphp
                    <label class="pa-check-row" @if ($covered === null) data-group-empty @endif>
                        <input type="checkbox" name="fields[]" value="{{ $group }}" class="ui-checkbox" @checked($covered !== null && $group !== 'meta_description') @disabled($covered === null) data-translate-field>
                        <span class="flex-1 font-medium">{{ $groupLabel($group) }}</span>
                        <span class="pa-dots" aria-label="{{ __('ai::actions.translate.coverage') }}">
                            @foreach ($targets as $code => $name)
                                <span class="pa-dot" @if ($covered[$code] ?? false) data-on @endif title="{{ $name }}" data-dot="{{ $group }}|{{ $code }}"></span>
                            @endforeach
                        </span>
                    </label>
                @endforeach
                <p class="pa-error" hidden role="alert" data-field-error>{{ __('ai::actions.translate.pick_field') }}</p>
            </fieldset>

            <fieldset class="pa-panel-box content-start" @disabled($locked)>
                <x-ui::switch name="overwrite" :label="__('ai::actions.translate.overwrite')" :checked="false" />
                <x-ui::switch name="keep_terms" :label="__('ai::actions.translate.keep_terms')" :checked="true" />
                @if ($tool['terms'] !== [])
                    <p class="pa-muted">{{ __('ai::actions.translate.protected', ['terms' => implode(', ', $tool['terms'])]) }}</p>
                @endif
                <p class="pa-muted" data-words data-words-map="{{ json_encode($overview['words']) }}" data-template="{{ __('ai::actions.translate.words', ['words' => '__WORDS__']) }}" data-provider="{{ collect([$tool['provider'] ? __('ai::actions.translate.provider', ['provider' => $tool['provider']]) : null, __('ai::actions.translate.free')])->filter()->implode(' · ') }}"></p>
            </fieldset>
        </form>

        <div class="pa-banner" data-tone="info" data-translate-state="setup" @if ($locked) hidden @endif>
            <x-ui::icon name="info" :size="20" class="pa-banner-icon" />
            <div class="grid gap-0.5">
                <p class="pa-banner-title">{{ __('ai::actions.translate.setup_title') }}</p>
                <p class="pa-banner-text">{{ __('ai::actions.translate.setup_text') }}</p>
            </div>
        </div>

        <div class="pa-running" hidden data-translate-state="running">
            <div class="flex items-center justify-between gap-3">
                <p class="pa-running-title" data-running-title data-template="{{ __('ai::actions.translate.running_title', ['fields' => '__FIELDS__', 'languages' => '__LANGUAGES__']) }}"></p>
                <span class="pa-running-percent" dir="ltr" data-running-percent></span>
            </div>
            <progress class="pa-progress" max="100" value="5" data-running-bar></progress>
            <ul class="grid gap-3" data-running-rows></ul>
            <div class="pa-banner" data-tone="info">
                <x-ui::icon name="info" :size="20" class="pa-banner-icon" />
                <div class="grid gap-0.5">
                    <p class="pa-banner-title">{{ __('ai::actions.translate.short_job') }}</p>
                    <p class="pa-banner-text">{{ __('ai::actions.translate.short_job_text') }}</p>
                </div>
            </div>
        </div>

        <div class="grid gap-4" hidden data-translate-state="preview">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="pa-tabs pa-tabs-sm" role="tablist" data-preview-tabs></div>
                <p class="pa-muted">{{ __('ai::actions.translate.edit_hint') }}</p>
            </div>
            <div class="pa-table-wrap">
                <table class="pa-table pa-tr-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('ai::actions.translate.col_field') }}</th>
                            <th scope="col" data-col-source data-template="{{ __('ai::actions.translate.col_source', ['language' => '__L__']) }}"></th>
                            <th scope="col" data-col-target data-template="{{ __('ai::actions.translate.col_target', ['language' => '__L__']) }}"></th>
                            <th scope="col">{{ __('ai::actions.translate.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody data-preview-rows></tbody>
                </table>
            </div>
        </div>

        <div class="pa-banner" data-tone="success" hidden role="status" data-translate-state="applied">
            <x-ui::icon name="check" :size="20" class="pa-banner-icon" />
            <div class="grid gap-0.5">
                <p class="pa-banner-title" data-applied-title></p>
                <p class="pa-banner-text">{{ __('ai::actions.translate.applied_text') }}</p>
            </div>
        </div>

        <template data-translate-editor><div>@include('content::admin.partials.rich-editor', ['name' => '', 'errorKey' => '', 'label' => __('ai::actions.translate.groups.description'), 'value' => '', 'dir' => 'auto', 'required' => false, 'minHeight' => 'min-h-40'])</div></template>
        <template data-running-row>
            <li class="pa-running-row">
                <span class="pa-tr-icon"><x-ui::icon name="aia-translate" :size="20" /></span>
                <span class="grid min-w-0 flex-1 gap-2">
                    <span class="pa-running-row-title" data-row-title></span>
                    <progress class="pa-progress pa-progress-sm" max="100" value="5" data-row-bar></progress>
                </span>
                <span class="pa-chip" data-row-chip></span>
            </li>
        </template>
        <span hidden data-translate-texts
            data-changed="{{ __('ai::actions.translate.changed') }}"
            data-new="{{ __('ai::actions.translate.new') }}"
            data-same="{{ __('ai::actions.translate.same') }}"
            data-done="{{ __('ai::actions.status.done') }}"
            data-failed="{{ __('ai::actions.status.failed') }}"
            data-running="{{ __('ai::actions.status.running') }}"
            data-queued="{{ __('ai::actions.status.queued') }}"
            data-retry="{{ __('ai::actions.retry') }}"
            data-empty="{{ __('ai::actions.translate.empty_error') }}"
            data-too-long="{{ __('ai::actions.translate.too_long', ['max' => '__MAX__']) }}"
            data-apply-label="{{ __('ai::actions.translate.apply', ['count' => '__COUNT__']) }}"
            data-applied="{{ __('ai::actions.translate.applied_title', ['count' => '__COUNT__']) }}"
            data-translated="{{ __('ai::actions.translate.status.translated', ['date' => __('ai::actions.translate.today')]) }}"
            data-variant="{{ __('ai::actions.translate.variant') }}"
            data-generic="{{ __('ai::tools.errors.generic') }}"></span>
    </div>

    <template data-modal-note>{{ __('ai::actions.translate.footer_note') }}</template>
    {{-- The modal footer is row-reverse: the primary action comes first in the DOM. --}}
    <template data-modal-footer>
        <x-ui::button icon="aia-translate" :disabled="$locked" :title="$noLanguages ? __('ai::actions.translate.no_languages_text') : $reason" data-translate-run>{{ __('ai::actions.translate.translate') }}</x-ui::button>
        <x-ui::button icon="check" hidden data-translate-apply>{{ __('ai::actions.translate.apply', ['count' => 0]) }}</x-ui::button>
        <x-ui::button variant="secondary" hidden data-translate-back>{{ __('ai::actions.back') }}</x-ui::button>
        <x-ui::button variant="secondary" data-overlay-close data-translate-cancel>{{ $locked ? __('ai::actions.close') : __('ai::actions.cancel') }}</x-ui::button>
    </template>
</div>
