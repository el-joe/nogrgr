{{--
    Reason an AI action cannot run now (AiAvailability::reason — provider cannot do it, not
    connected, last test failed), shown next to its disabled button (decision #185).
    @param string $reason  @param string|null $class
--}}
<p class="flex items-start gap-1.5 text-xs text-warning {{ $class ?? '' }}" role="note" data-ai-unavailable-reason>
    <x-ui::icon name="alert-triangle" :size="14" class="mt-0.5 shrink-0" />
    <span>{{ $reason }}</span>
</p>
