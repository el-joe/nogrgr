{{--
    Store host problem page in the central website design (decision #201): unknown store
    sub-domain, platform-reserved sub-domain, custom domain not connected / not verified,
    closed store, store still being prepared. Static (no database reads), noindex; the host is
    the only request detail shown. Inputs: $problem (App\Shared\Tenancy\StoreHostProblem), $host.
--}}
@php
    $has = fn (string $name): bool => \Illuminate\Support\Facades\Route::has($name);
    $app = config('app.name');
    $key = 'content::site.errors.store.'.$problem->value;
    $title = __($key.'_title');
    $platformHome = [$has('central.home') ? route('central.home') : url('/'), __('content::site.errors.platform_home', ['app' => $app])];
    $templates = $has('central.templates') ? [route('central.templates'), __('content::site.errors.browse_templates')] : null;
    $createStore = $has('central.register') ? [route('central.register'), __('content::site.errors.create_store')] : null;
    $ownerLogin = $has('central.login') ? [route('central.login'), __('content::site.errors.owner_sign_in')] : null;

    [$primary, $secondary, $links] = match ($problem) {
        \App\Shared\Tenancy\StoreHostProblem::Preparing => [[request()->fullUrl(), __('content::site.errors.store.refresh')], $platformHome, []],
        \App\Shared\Tenancy\StoreHostProblem::DomainNotConnected, \App\Shared\Tenancy\StoreHostProblem::DomainPending => [$ownerLogin ?? $platformHome, $ownerLogin ? $platformHome : null, array_values(array_filter([$createStore]))],
        default => [$platformHome, $templates, array_values(array_filter([$createStore]))],
    };
@endphp
<x-central::layout :title="$title" page="site-error" noindex static>
    @include('content::central.errors._body', [
        'icon' => $problem->icon(),
        'label' => (string) $problem->status(),
        'title' => $title,
        'text' => __($key.'_text', ['host' => $host, 'app' => $app]),
        'hint' => __($key.'_hint'),
        'primary' => $primary,
        'secondary' => $secondary,
        'links' => $links,
    ])
</x-central::layout>
