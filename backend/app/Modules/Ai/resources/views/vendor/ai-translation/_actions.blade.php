{{-- Run history actions: Run again (latest completed run of a language; paid custom run when the admin set a price, decision #199) / Retry (latest failed run, always free). --}}
@use('App\Modules\Localization\Enums\TranslationRunStatus')
{{-- Both start the store-translation provider: disabled with the reason when it cannot run (decision #187). --}}
@php($aiUnavailable = $canManage && $isLatest && in_array($row->status, [TranslationRunStatus::Completed, TranslationRunStatus::Failed], true) ? \App\Modules\Ai\Support\AiActions::reason(\App\Modules\Ai\Enums\AiAction::StoreTranslation) : null)
@if ($canManage && $isLatest && $row->status === TranslationRunStatus::Completed)
    @if ($aiUnavailable !== null)
        <div class="grid justify-items-end gap-1">
            <x-ui::button size="sm" variant="secondary" disabled :title="$aiUnavailable" data-ai-unavailable>{{ __('ai::ai_translation.actions.run_again') }}</x-ui::button>
            @include('ai::partials.unavailable', ['reason' => $aiUnavailable])
        </div>
    @elseif (($customPrice = app(\App\Modules\Localization\Services\CustomTranslationService::class)->price())->isPositive())
        {{-- A new run of the store's content is a paid custom run (decision #199): open the payment form, language preselected. --}}
        <x-ui::button size="sm" variant="secondary" :href="vendor_route('settings.ai-translation', ['translate' => $row->language_code]).'#ai-translation-parts'">{{ __('ai::ai_translation.actions.run_again_paid', ['price' => $customPrice->format()]) }}</x-ui::button>
    @else
        <x-ui::button size="sm" variant="secondary" :href="vendor_route('settings.ai-translation.run-again', ['run' => $row->id])" data-confirm-method="POST" data-confirm-tone="brand" :data-confirm-title="__('ai::ai_translation.actions.run_again')" :data-confirm="__('ai::ai_translation.actions.run_again_confirm', ['language' => $name])">{{ __('ai::ai_translation.actions.run_again') }}</x-ui::button>
    @endif
@elseif ($canManage && $isLatest && $row->status === TranslationRunStatus::Failed)
    @if ($aiUnavailable !== null)
        <div class="grid justify-items-end gap-1">
            <x-ui::button size="sm" variant="secondary" disabled :title="$aiUnavailable" data-ai-unavailable>{{ __('ai::ai_translation.actions.retry') }}</x-ui::button>
            @include('ai::partials.unavailable', ['reason' => $aiUnavailable])
        </div>
    @else
        <x-ui::button size="sm" variant="secondary" :href="vendor_route('settings.ai-translation.retry', ['run' => $row->id])" data-confirm-method="POST" data-confirm-tone="brand" :data-confirm-title="__('ai::ai_translation.actions.retry')" :data-confirm="__('ai::ai_translation.actions.retry_confirm', ['language' => $name])">{{ __('ai::ai_translation.actions.retry') }}</x-ui::button>
    @endif
@else
    <span class="text-ink-muted" aria-label="{{ __('ai::ai_translation.actions.none') }}">—</span>
@endif
