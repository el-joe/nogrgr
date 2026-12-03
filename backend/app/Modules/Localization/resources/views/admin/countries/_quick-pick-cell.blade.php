{{--
    Countries list: store setup quick pick (decision #203). Managers get the inline switch (same
    pattern as Active) with the position; a disabled country's switch is off and disabled with
    the reason as tooltip. Viewers see the badge.
--}}
@if (auth('admin')->user()?->can('localization.countries.manage'))
    <span class="inline-flex items-center gap-2" @unless ($country->is_active) title="{{ __('localization::admin.countries.quick_pick_needs_active') }}" @endunless>
        <x-ui::switch :name="'is_quick_pick_'.$country->id" field="is_quick_pick" :url="route('admin.localization.countries.quick-pick', $country)" :checked="$country->is_quick_pick && $country->is_active" :disabled="! $country->is_active" :aria-label="__('localization::admin.countries.quick_pick_toggle', ['name' => $country->name])" :aria-description="$country->is_active ? null : __('localization::admin.countries.quick_pick_needs_active')" />
        @if ($country->is_quick_pick && $country->quick_pick_order !== null)
            <span class="text-xs font-medium text-ink-secondary" dir="ltr">#{{ $country->quick_pick_order }}</span>
        @endif
    </span>
@elseif ($country->is_quick_pick)
    <x-ui::badge tone="info">{{ $country->quick_pick_order !== null ? __('localization::admin.countries.quick_pick_badge', ['order' => $country->quick_pick_order]) : __('localization::admin.countries.quick_pick_badge_plain') }}</x-ui::badge>
@else
    <span class="text-ink-muted">—</span>
@endif
