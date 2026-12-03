{{-- Header tabs of an action modal (pills, design 341:10970): $first = label of the work tab, $count = History runs. --}}
<template data-modal-filters>
    <div class="pa-tabs" role="tablist" aria-label="{{ __('ai::actions.tabs_label') }}">
        <button type="button" class="pa-tab" role="tab" aria-selected="true" data-pa-tab="main">{{ $first }}</button>
        <button type="button" class="pa-tab" role="tab" aria-selected="false" data-pa-tab="history">{{ __('ai::actions.history.tab') }} · <span data-pa-history-count>{{ $count }}</span></button>
    </div>
</template>
