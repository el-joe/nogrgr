{{--
    "Create your Ad" Ad Studio — modal body (approved design 345:11453 on "Vendor product AI
    actions — additions", decision #219). Remote-modal fragment of #ad-studio-modal
    (ai::vendor.ad-studio.modal): the header strip (6-step stepper / phone "Step n of 6" +
    progress / Studio · My ads pills), footer note and footer buttons come as <template data-modal-*> slots.
    Views: steps 1–6 (format 345:11647, script 345:11875, voice-over 345:12032, images
    345:12194, music 345:12333, review 345:12436) beside the "Your ad" summary; generating
    345:12550; result player 345:12658; My ads 345:12744; disabled-with-reason 345:12963.
    Behaviour: panels/vendor/ad-studio/studio.js. Data: $studio (AdStudioService::modal).
--}}
@php
    $product = $studio['product'];
    $available = $studio['available'];
    $disabled = $available['disabled'] !== null;
    $canManage = $studio['can_manage'];
    $locked = $disabled || ! $canManage;
    $historyTotal = count($studio['history']);
    $steps = ['format', 'script', 'voice', 'images', 'music', 'generate'];
    $name = $product['name'] ?? null;
    $subtitle = $name !== null ? __('ai::ad_studio.studio.subtitle', ['product' => "\u{2068}".\Illuminate\Support\Str::limit($name, 80)."\u{2069}"]) : __('ai::ad_studio.studio.subtitle_empty');
    $client = [
        'product' => $product,
        'gallery' => $studio['gallery'],
        'languages' => $studio['languages'],
        'locale' => $studio['locale'],
        'durations' => $studio['durations'],
        'goals' => $studio['goals'],
        'roles' => $studio['roles'],
        'plans' => $studio['plans'],
        'templates' => $studio['templates'],
        'voices' => $studio['voices'],
        'tracks' => $studio['tracks'],
        'moods' => $studio['moods'],
        'available' => $available,
        'quota' => $studio['quota'],
        'history' => $studio['history'],
        'active' => $studio['active'],
        'open' => $studio['open'],
        'live' => $studio['live'],
        'urls' => $studio['urls'],
        'canManage' => $canManage,
        'locked' => $locked,
        'placements' => collect($studio['placements'])->pluck('label', 'value'),
        'formats' => $studio['formats'],
        'texts' => [
            'steps' => collect($steps)->mapWithKeys(fn (string $step): array => [$step => __('ai::ad_studio.studio.steps.'.$step)]),
            'next' => __('ai::ad_studio.studio.next', ['step' => '__STEP__']),
            'stepOf' => __('ai::ad_studio.studio.step_of', ['current' => '__N__', 'total' => count($steps), 'name' => '__NAME__']),
            'summary' => __('ai::ad_studio.studio.summary'),
            'script' => __('ai::ad_studio.studio.script'),
            'voice' => __('ai::ad_studio.studio.voice'),
            'images' => collect(__('ai::ad_studio.studio.images'))->except(['prompts']),
            'music' => collect(__('ai::ad_studio.studio.music'))->except(['tracks']),
            'review' => __('ai::ad_studio.studio.review'),
            'progress' => __('ai::ad_studio.studio.progress'),
            'result' => __('ai::ad_studio.studio.result'),
            'history' => __('ai::ad_studio.studio.history'),
            'format' => __('ai::ad_studio.studio.format'),
            'formats' => __('ai::ad_studio.studio.formats'),
            'myAds' => __('ai::ad_studio.studio.tabs.history'),
            'generic' => __('ai::ad_studio.errors.generic'),
            'load' => __('ai::ad_studio.errors.load'),
            'productRequired' => __('ai::ad_studio.errors.product_required'),
            'genders' => __('ai::ad_studio.studio.voice.genders'),
        ],
    ];
@endphp
<div class="ads-root" data-ad-studio-root
    data-modal-title="{{ __('ai::ad_studio.studio.title') }}"
    data-modal-subtitle="{{ $subtitle }}"
    @if ($locked) data-locked @endif>
    <script type="application/json" data-ad-studio-data>@json($client)</script>

    {{-- Header strip: stepper (desktop) / "Step n of 6" + bar (phone) / Studio · My ads pills. --}}
    <template data-modal-filters>
        <div class="ads-head" data-ads-head data-mode="steps">
            <div class="ads-head-steps">
                <ol class="ads-stepper" aria-label="{{ __('ai::ad_studio.studio.steps.label') }}" data-ads-stepper>
                    @foreach ($steps as $index => $step)
                        @if ($index > 0)
                            <li class="ads-step-line" aria-hidden="true" data-ads-line="{{ $index + 1 }}"></li>
                        @endif
                        <li class="ads-step" data-ads-step-dot="{{ $index + 1 }}" data-state="{{ $index === 0 ? 'current' : 'idle' }}">
                            <button type="button" class="ads-step-btn" data-ads-goto="{{ $index + 1 }}" @if ($index > 0) disabled @endif @if ($index === 0) aria-current="step" @endif>
                                <span class="ads-step-dot"><span class="ads-step-num">{{ $index + 1 }}</span><x-ui::icon name="check" :size="16" class="ads-step-check" /></span>
                                <span class="ads-step-label">{{ __('ai::ad_studio.studio.steps.'.$step) }}</span>
                            </button>
                        </li>
                    @endforeach
                </ol>
                <button type="button" class="ads-myads-link" data-ads-tab-open="history" @if ($historyTotal === 0) hidden @endif>
                    <x-ui::icon name="aia-history" :size="18" />
                    <span>{{ __('ai::ad_studio.studio.tabs.history') }} · <span data-ads-history-count>{{ $historyTotal }}</span></span>
                </button>
                <div class="ads-phone-progress" data-ads-phone-progress>
                    <p class="ads-phone-step" data-ads-phone-label aria-live="polite">{{ __('ai::ad_studio.studio.step_of', ['current' => 1, 'total' => count($steps), 'name' => __('ai::ad_studio.studio.steps.format')]) }}</p>
                    <span class="ads-phone-bar" aria-hidden="true"><span data-ads-phone-fill></span></span>
                </div>
            </div>
            <div class="ads-tabs" role="tablist" aria-label="{{ __('ai::ad_studio.studio.tabs.label') }}" data-ads-tabs>
                <button type="button" role="tab" class="ads-tab" aria-selected="true" data-ads-tab="studio">{{ __('ai::ad_studio.studio.tabs.studio') }}</button>
                <button type="button" role="tab" class="ads-tab" aria-selected="false" data-ads-tab="history">{{ __('ai::ad_studio.studio.tabs.history') }} · <span data-ads-history-count>{{ $historyTotal }}</span></button>
            </div>
        </div>
    </template>

    <template data-modal-note><span data-ads-note>{{ __('ai::ad_studio.studio.draft_note') }}</span></template>

    <template data-modal-footer>
        <div class="ads-footer" data-ads-footer>
            <x-ui::button variant="secondary" size="lg" data-ads-action="back">{{ __('ai::ad_studio.studio.back') }}</x-ui::button>
            <x-ui::button variant="secondary" size="lg" data-overlay-close data-ads-action="close" hidden>{{ __('ai::ad_studio.studio.close') }}</x-ui::button>
            <x-ui::button variant="secondary" size="lg" data-ads-action="cancel" hidden>{{ __('ai::ad_studio.studio.progress.cancel') }}</x-ui::button>
            <x-ui::button size="lg" icon="arrow-right" class="ads-next" data-ads-action="next" :disabled="$locked">{{ __('ai::ad_studio.studio.next', ['step' => __('ai::ad_studio.studio.steps.script')]) }}</x-ui::button>
            <x-ui::button size="lg" icon="sparkles" data-ads-action="generate" hidden :disabled="$locked" :loading-text="__('ai::ad_studio.studio.review.generating')">{{ __('ai::ad_studio.studio.review.generate') }}</x-ui::button>
            <x-ui::button size="lg" data-overlay-close data-ads-action="notify" hidden>{{ __('ai::ad_studio.studio.progress.close') }}</x-ui::button>
            <x-ui::button size="lg" icon="plus" data-ads-action="new" hidden :disabled="$locked">{{ __('ai::ad_studio.studio.history.new') }}</x-ui::button>
        </div>
    </template>

    {{-- ===== Steps ===== --}}
    <div class="ads-view" data-ads-view="steps">
        <div class="ads-layout" data-ads-layout>
            <div class="ads-main">
                @if ($disabled)
                    <div class="ads-banner" data-tone="warning" role="note" data-ads-disabled>
                        <x-ui::icon name="alert-triangle" :size="20" class="ads-banner-icon" />
                        <div class="ads-banner-copy">
                            <p class="ads-banner-title">{{ $available['disabled_title'] }}</p>
                            <p class="ads-banner-text" data-ai-unavailable-reason>{{ $available['disabled'] }}</p>
                        </div>
                        @if ($studio['urls']['subscription'])
                            <x-ui::button variant="secondary" href="{{ $studio['urls']['subscription'] }}" class="ads-banner-action">{{ __('ai::ad_studio.studio.disabled.upgrade') }}</x-ui::button>
                        @endif
                    </div>
                @endif

                @include('ai::vendor.ad-studio.studio._format')
                @include('ai::vendor.ad-studio.studio._script')
                @include('ai::vendor.ad-studio.studio._voice')
                @include('ai::vendor.ad-studio.studio._images')
                @include('ai::vendor.ad-studio.studio._music')
                @include('ai::vendor.ad-studio.studio._review')
            </div>

            @include('ai::vendor.ad-studio.studio._summary')
        </div>
    </div>

    @include('ai::vendor.ad-studio.studio._progress')
    @include('ai::vendor.ad-studio.studio._result')
    @include('ai::vendor.ad-studio.studio._history')
    @include('ai::vendor.ad-studio.studio._templates')
</div>
