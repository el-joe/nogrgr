{{--
    Admin › Languages "AI translation" column (decision #184): the latest admin run of each
    kind for the language — catalogue and static texts — as a status chip that opens the
    run's progress modal (live progress; Retry there for failed parts).
    @param \App\Modules\Localization\Models\Language $language
    @param array<string, array{id: int, kind: string, status: \App\Modules\Ai\Enums\AdminTranslationRunStatus, active: bool, progress: int, failed: int}> $runs
--}}
@if ($language->code === \App\Modules\Localization\Models\Language::FALLBACK)
    <span class="text-xs text-ink-muted">{{ __('localization::admin.languages.ai.source') }}</span>
@elseif ($runs === [])
    <span class="text-xs text-ink-muted" data-ai-run-cell="{{ $language->code }}">{{ __('localization::admin.languages.ai.never') }}</span>
@else
    <span class="flex flex-wrap items-center gap-1.5" data-ai-run-cell="{{ $language->code }}" data-ai-run-cell-active="{{ collect($runs)->contains('active', true) ? '1' : '0' }}">
        @foreach ($runs as $run)
            <button type="button" class="inline-flex rounded-full focus-visible:outline-2" data-ai-run-open data-url="{{ route('admin.localization.ai-translation.runs.show', $run['id']) }}" data-run-kind="{{ $run['kind'] }}" data-run-status="{{ $run['status']->value }}" title="{{ __('localization::admin.languages.ai.open') }}">
                <x-ui::badge :tone="$run['status']->tone()" dot>{{ __('ai::admin_translation.kinds.'.$run['kind']) }} · {{ $run['active'] ? __('localization::admin.languages.ai.percent', ['percent' => $run['progress']]) : $run['status']->label() }}</x-ui::badge>
            </button>
        @endforeach
    </span>
@endif
