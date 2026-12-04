{{--
    Vendor side nav — grouped collapsible dropdowns (decision #158; Figma 292:53124 light,
    292:53355 dark, 294:39296 collapsed rail + flyout, 294:39494 mobile drawer; components
    VNav/Item 292:39379, VNav/Child 292:39404, VNav/Rail item 292:39437).
    Every group is a <button aria-expanded aria-controls> (8 px marker + start-rounded pill,
    icon 24, label 16, chevron 16); its children (40 h, 44 px indent with a 1 px guide, dot
    6 + label 14, count badge) slide open below it. The group holding the current page
    renders "Group active" and is the only group open on load (every other group starts
    collapsed, nothing is remembered between pages; decision #165); within a page several
    groups may be toggled open (resources/js/panels/ui/sidebar.js, data-nav-multi).
    A group with one visible child arrives from NavigationBuilder as a plain link (leaf).
    Collapsed rail (80, 1024–1279 or the bottom toggle): icons only, the children list
    becomes a flyout with the group title. < 1024: 304 px drawer with scrim.
--}}
@props(['sections' => [], 'counts' => [], 'homeUrl' => null, 'storeName' => null, 'logoUrl' => null, 'logoText' => null, 'badgesUrl' => null])
@php
    // A group without its own badge key sums its children (NavigationBuilder "badges");
    // <x-ui::nav-badge> slots + :badges-url feed the live refresh (panels/ui/sidebar-badges.js).
    $sum = fn (array $keys) => array_sum(array_map(fn (string $key): int => (int) ($counts[$key] ?? 0), $keys));
    $logoutUrl = app(\App\Shared\Navigation\PanelShell::class)->url('vendor', 'logout');
    $brand = fn (string $file) => \Illuminate\Support\Facades\Vite::asset('resources/images/vendor/brand/'.$file);
@endphp
<aside id="app-sidebar" class="ui-sidebar vnd-sidebar" data-sidebar-root data-nav-multi aria-label="{{ __('ui.sidebar.label') }}" @if ($badgesUrl) data-badges-url="{{ $badgesUrl }}" @endif data-badge-label="{{ __('ui.sidebar.badge_pending', ['count' => ':count']) }}">
    <div class="ui-sidebar-head vnd-sidebar-head">
        <a @if ($homeUrl) href="{{ $homeUrl }}" @endif class="vnd-logo" dir="ltr" aria-label="{{ __('ui.sidebar.home') }}">
            <img src="{{ $brand('mark.avif') }}" alt="" width="39" height="40" class="vnd-logo-mark">
            <img src="{{ $brand('wordmark.avif') }}" alt="Nogrgr" width="105" height="24" class="ui-sidebar-wordmark vnd-logo-word dark:hidden">
            <img src="{{ $brand('wordmark-dark.avif') }}" alt="Nogrgr" width="105" height="24" class="ui-sidebar-wordmark vnd-logo-word hidden dark:block">
        </a>
        <button type="button" data-sidebar-toggle class="vnd-square vnd-drawer-close ms-auto lg:hidden" aria-controls="app-sidebar" aria-label="{{ __('ui.sidebar.close_menu') }}" title="{{ __('ui.sidebar.close_menu') }}">
            <x-ui::icon name="x" :size="20" />
        </button>
    </div>

    <nav class="ui-sidebar-nav vnd-sidebar-nav min-h-0 flex-1 overflow-y-auto overflow-x-hidden" aria-label="{{ __('ui.sidebar.main') }}">
        @foreach ($sections as $section)
            <ul class="vnd-nav-list" role="list" @if ($section['label']) aria-label="{{ $section['label'] }}" @endif>
                @foreach ($section['items'] as $item)
                    @php
                        $itemCount = $sum($item['badges']);
                        $isGroup = $item['children'] !== [];
                        $listId = 'nav-sub-'.\Illuminate\Support\Str::slug($item['key']);
                    @endphp
                    @if ($isGroup)
                        <li class="vnd-nav-group" data-nav-group="{{ $item['key'] }}" data-nav-item="{{ $item['key'] }}" @if ($item['open']) data-open data-active-group @endif>
                            <button type="button" data-nav-group-toggle @class(['ui-nav-link vnd-nav-link vnd-nav-parent', 'is-group-active' => $item['active']]) aria-expanded="{{ $item['open'] ? 'true' : 'false' }}" aria-controls="{{ $listId }}" title="{{ $item['label'] }}">
                                <span class="vnd-nav-rail" aria-hidden="true"></span>
                                <span class="vnd-nav-pill">
                                    @if ($item['icon'])<x-ui::icon :name="$item['icon']" :size="24" />@endif
                                    <span class="ui-nav-label min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                                    @if ($item['badges'] !== [])
                                        <x-ui::nav-badge :keys="$item['badges']" :count="$itemCount" badge-class="ui-nav-count vnd-nav-count" />
                                    @endif
                                    <x-ui::icon name="tp-chevron-down" :size="16" class="ui-nav-chevron vnd-nav-chevron" />
                                </span>
                            </button>
                            <div id="{{ $listId }}" class="ui-nav-children vnd-nav-children">
                                <div class="vnd-nav-children-inner">
                                    <p class="vnd-flyout-title" aria-hidden="true">{{ $item['label'] }}</p>
                                    <ul role="list" aria-label="{{ $item['label'] }}">
                                        @foreach ($item['children'] as $child)
                                            <li>
                                                <a href="{{ $child['url'] }}" @class(['ui-nav-link vnd-nav-child', 'is-active' => $child['active']]) @if ($child['active']) aria-current="page" @endif>
                                                    <span class="vnd-nav-guide" aria-hidden="true"></span>
                                                    <span class="vnd-nav-child-pill">
                                                        <span class="vnd-nav-dot" aria-hidden="true"></span>
                                                        <span class="min-w-0 flex-1 truncate">{{ $child['label'] }}</span>
                                                        @if ($child['badges'] !== [])
                                                            <x-ui::nav-badge :keys="$child['badges']" :count="$sum($child['badges'])" badge-class="vnd-nav-child-count" />
                                                        @endif
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </li>
                    @else
                        <li data-nav-item="{{ $item['key'] }}">
                            <a href="{{ $item['url'] }}" @class(['ui-nav-link vnd-nav-link', 'is-active' => $item['active']]) @if ($item['active']) aria-current="page" @endif title="{{ $item['label'] }}">
                                <span class="vnd-nav-rail" aria-hidden="true"></span>
                                <span class="vnd-nav-pill">
                                    @if ($item['icon'])<x-ui::icon :name="$item['icon']" :size="24" />@endif
                                    <span class="ui-nav-label min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                                    @if ($item['badges'] !== [])
                                        <x-ui::nav-badge :keys="$item['badges']" :count="$itemCount" badge-class="ui-nav-count vnd-nav-count" />
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
        @endforeach
    </nav>

    <div class="ui-sidebar-foot vnd-store-card-wrap">
        <div class="vnd-store-card">
            <div class="flex min-w-0 items-center gap-3">
                <span class="vnd-store-avatar size-12">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="" class="size-full bg-media object-contain" loading="lazy" width="48" height="48">
                    @elseif ($logoText)
                        <x-vendor::logo-mark :logo="$logoText" />
                    @else
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) $storeName, 0, 2)) }}
                    @endif
                </span>
                <span class="ui-sidebar-user-text grid min-w-0 leading-normal">
                    <span class="truncate text-base font-semibold text-ink">{{ $storeName }}</span>
                    <span class="truncate text-xs text-ink-secondary">{{ __('platform::vendor.workspace') }}</span>
                </span>
            </div>
            @if ($logoutUrl)
                <form method="POST" action="{{ $logoutUrl }}" class="ui-sidebar-user-text">
                    @csrf
                    <button type="submit" class="vnd-square size-9 text-[#5e5e5e] hover:bg-surface hover:text-ink dark:text-ink-secondary" aria-label="{{ __('identity::auth.logout') }}" title="{{ __('identity::auth.logout') }}">
                        <x-ui::icon name="tp-logout" :size="24" data-flip />
                    </button>
                </form>
            @endif
        </div>
        <button type="button" data-sidebar-toggle class="vnd-rail-toggle" aria-controls="app-sidebar" aria-label="{{ __('navigation.vendor.collapse_sidebar') }}" title="{{ __('navigation.vendor.collapse_sidebar') }}" data-label-collapse="{{ __('navigation.vendor.collapse_sidebar') }}" data-label-expand="{{ __('navigation.vendor.expand_sidebar') }}">
            <span class="vnd-rail-toggle-icons" aria-hidden="true">
                <x-ui::icon name="chevron-left" :size="16" data-flip />
                <x-ui::icon name="chevron-left" :size="16" data-flip />
            </span>
        </button>
    </div>
</aside>
<div class="ui-sidebar-scrim" data-sidebar-scrim aria-hidden="true"></div>
