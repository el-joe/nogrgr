{{--
    Error state (empty-state art in the danger tone + retry). The retry button reloads the
    page, or the DataTable `retry-table` (id), or dispatches `retry-event` so a widget refetches
    (resources/js/panels/ui/states.js). Extra actions go in the slot.
    <x-ui::error-state :description="__('…')" retry-table="orders" />
--}}
@props(['title' => null, 'description' => null, 'retryLabel' => null, 'retryTable' => null, 'retryEvent' => null, 'retry' => true, 'compact' => false])
<x-ui::empty-state variant="error" :title="$title" :description="$description" :compact="$compact" {{ $attributes->class('ui-error-state') }}>
    @if ($retry)
        <x-ui::button variant="secondary" icon="refresh" data-retry :data-retry-table="$retryTable" :data-retry-event="$retryEvent">{{ $retryLabel ?? __('ui.retry') }}</x-ui::button>
    @endif
    {{ $slot }}
</x-ui::empty-state>
