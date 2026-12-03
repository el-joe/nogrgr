{{--
    Menu item: 36h, radius 6. tone="danger" items go last and use the danger colour;
    pass data-confirm="…" (and data-confirm-method="DELETE") to route through the Confirm Dialog.
    disabled=true renders a native disabled button (no click, skipped by the keyboard);
    reason="…" also disables it and shows why under the label (e.g. an AI action whose
    provider cannot run, decision #187).
--}}
@props(['href' => null, 'icon' => null, 'tone' => null, 'type' => 'button', 'disabled' => false, 'reason' => null])
@php($isDisabled = $disabled || filled($reason))
@if ($href && ! $isDisabled)
    <a href="{{ $href }}" role="menuitem" tabindex="-1" @if ($tone) data-tone="{{ $tone }}" @endif {{ $attributes->class(['ui-menu-item']) }}>
        @if ($icon)<x-ui::icon :name="$icon" :size="16" />@endif
        <span class="min-w-0 flex-1 truncate">{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" role="menuitem" tabindex="-1" @if ($tone) data-tone="{{ $tone }}" @endif @disabled($isDisabled) @if ($isDisabled) aria-disabled="true" @endif @if (filled($reason)) title="{{ $reason }}" @endif {{ $attributes->class(['ui-menu-item']) }}>
        @if ($icon)<x-ui::icon :name="$icon" :size="16" />@endif
        @if (filled($reason))
            <span class="grid min-w-0 flex-1 gap-0.5">
                <span class="truncate">{{ $slot }}</span>
                <span class="ui-menu-item-reason">{{ $reason }}</span>
            </span>
        @else
            <span class="min-w-0 flex-1 truncate">{{ $slot }}</span>
        @endif
    </button>
@endif
