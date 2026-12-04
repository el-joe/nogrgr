{{--
    Vendor (store) panel shell — client Tenant Panel Layout 12:10147 (decision #101):
    side menu 12:15498 (grouped dropdowns 292:53124, decision #158), top bar 12:15522,
    page bg #F3F3F3 (mobile #FFF5F3 + bottom nav 12:11131). Content is fluid beside the
    sidebar with 24 px gutters (16 under 640); only above 2000 px viewports a 1680 safety
    cap applies (.vnd-content). Impersonation banner (82:101033).
    Nav = config/navigation/vendor.php filtered by permission (PanelShell); the "setup"
    badge counts open setup checklist steps.
    `heading` / `subheading` put the page title in the black phone header (< 1024, client
    mobile frames e.g. 12:24611); the page hides its own desktop title there.
    <x-vendor::layout :title="…" page="vendor-onboarding">…</x-vendor::layout>
--}}
@props(['title' => null, 'page' => null, 'heading' => null, 'subheading' => null])
@php
    $shell = app(\App\Shared\Navigation\PanelShell::class)->for('vendor');
    $tenant = tenant();
    $store = $tenant instanceof \App\Modules\Platform\Models\Tenant ? $tenant : null;
    $storeUrl = $store ? \App\Modules\Platform\Services\StoreSettingsService::storeUrl($store) : null;
    $logoView = $store ? app(\App\Modules\Platform\Services\StoreSettingsService::class)->logoView((string) $store->name) : null;
    $logoUrl = $logoView?->isImage() ? $logoView->imageUrl : null;
    $logoText = $logoView?->isText() ? $logoView : null;
    $impersonation = app(\App\Modules\Identity\Services\VendorImpersonationService::class)->current(request());
@endphp
<x-layouts.document
    surface="vendor"
    :title="$title"
    :entries="['resources/css/vendor.css', 'resources/js/vendor.js']"
    body-class="ui-panel vnd-shell bg-canvas text-ink"
>
    <a href="#main" class="sr-only z-50 rounded-control bg-surface px-4 py-2 text-sm font-medium text-ink shadow-pop focus:not-sr-only focus:fixed focus:start-4 focus:top-4">{{ __('ui.skip_to_content') }}</a>

    <x-vendor::sidebar
        :sections="$shell['sections']"
        :counts="$shell['counts']"
        :home-url="$shell['homeUrl']"
        :badges-url="$shell['badgesUrl']"
        :store-name="$store?->name"
        :logo-url="$logoUrl"
        :logo-text="$logoText"
    />

    <div class="ui-shell-main flex min-h-screen flex-col">
        <x-vendor::topbar :shell="$shell" :store-url="$storeUrl" :store-name="$store?->name" :logo-url="$logoUrl" :logo-text="$logoText" />

        @if ($heading)
            <div class="vnd-mobile-head" data-mobile-head>
                <h1>{{ $heading }}</h1>
                @if ($subheading)
                    <p>{{ $subheading }}</p>
                @endif
            </div>
        @endif

        @if ($impersonation)
            <x-vendor::impersonation-banner :impersonation="$impersonation" :store-name="$store?->name" />
        @endif

        <main id="main" tabindex="-1" class="vnd-main flex-1 px-4 py-6 outline-none sm:px-6" @if ($page) data-page="{{ $page }}" @endif>
            <div {{ $attributes->class(['vnd-content grid w-full gap-8 *:min-w-0']) }}>
                {{ $slot }}
            </div>
        </main>
    </div>

    <x-vendor::bottom-nav :store-url="$storeUrl" :user="$shell['user']" />

    <x-ui::toasts />
    <x-ui::confirm />
</x-layouts.document>
