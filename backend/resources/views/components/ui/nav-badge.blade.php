{{--
    Sidebar count badge slot (admin / owner / affiliate sidebar and the vendor side nav).
    The slot (display: contents, so it never changes the row layout) is always rendered for
    a row with badge keys; the badge inside exists only while the count is above 0, and
    resources/js/panels/ui/sidebar-badges.js adds / updates / removes it live from the
    panel's badge endpoint. The number is decorative (aria-hidden, "99+" above 99); screen
    readers read "3 pending" from the sr-only twin. :dot-class adds the collapsed-rail dot.
    <x-ui::nav-badge :keys="['orders']" :count="$n" badge-class="ui-nav-count …" />
--}}
@props(['keys' => [], 'count' => 0, 'badgeClass' => '', 'dotClass' => null])
@php
    $count = max(0, (int) $count);
    $keyList = implode(' ', $keys);
@endphp
<span class="contents" data-nav-badge-slot data-nav-badge-keys="{{ $keyList }}" data-badge-class="{{ $badgeClass }}" @if ($dotClass) data-badge-dot="{{ $dotClass }}" @endif>@if ($count > 0)<span class="{{ $badgeClass }}" data-nav-badge="{{ $keyList }}" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span><span class="sr-only" data-nav-badge-label>{{ __('ui.sidebar.badge_pending', ['count' => $count]) }}</span>@if ($dotClass)<span class="{{ $dotClass }}" data-nav-badge-dot aria-hidden="true"></span>@endif @endif</span>
