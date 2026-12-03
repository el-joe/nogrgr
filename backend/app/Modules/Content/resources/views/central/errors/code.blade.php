{{--
    Any HTTP error in the central website design (decision #201): 400 / 401 / 403 / 405 / 410 /
    413 / 429 / 502 and every other status without its own Figma frame on the central host, and
    the last-resort page on every host (static = true: no database, no tenancy, texts from the
    lang files, built assets only). Same body as the Figma error frames (127:12974 …).
    Inputs: $code, optional $retryAfter (?Carbon, 429 / 503), $static (bool).
--}}
@php
    $code = (string) $code;
    $static ??= true;
    $retryAfter ??= null;
    $key = \App\Shared\Http\ErrorPages::textKey($code);
    $onCentralHost = in_array(request()->getHost(), \App\Shared\Tenancy\CentralDomains::all(), true);
    $platformHome = \Illuminate\Support\Facades\Route::has('central.home') ? route('central.home') : url('/');
    $home = $onCentralHost ? $platformHome : url('/');
    $current = request()->isMethod('GET') ? request()->fullUrl() : url('/');
    $previous = \App\Shared\Http\SafeRedirect::target(request()->headers->get('referer'), request());
    $back = $previous !== null && $previous !== request()->fullUrl() ? [$previous, __('content::site.errors.go_back')] : null;
    $homeAction = [$home, __('content::site.common.back_home')];
    $retry = [$current, __('content::site.errors.try_again')];

    $title = __('content::site.errors.'.$key.'_title');
    $text = match (true) {
        $key === '429' && $retryAfter !== null => __('content::site.errors.429_wait', ['seconds' => max(1, (int) ceil(now()->diffInSeconds($retryAfter, true)))]),
        $key === '503' => $retryAfter !== null
            ? __('content::site.errors.503_text', ['app' => config('app.name'), 'time' => $retryAfter->copy()->locale(app()->getLocale())->translatedFormat('H:i T')])
            : __('content::site.errors.503_text_generic', ['app' => config('app.name')]),
        default => __('content::site.errors.'.$key.'_text'),
    };

    [$primary, $secondary] = match (true) {
        $key === '401' && $onCentralHost && \Illuminate\Support\Facades\Route::has('central.login') => [[route('central.login'), __('content::site.errors.sign_in')], $homeAction],
        $key === '419' => [[$previous ?? $current, __('content::site.errors.reload')], $homeAction],
        in_array($key, ['429', '500', '502', '503'], true) => [$retry, $homeAction],
        default => [$homeAction, $back],
    };

    // Off the central host the platform home is one more way out (store host fallback pages).
    $links = $onCentralHost ? [] : [[$platformHome, __('content::site.errors.platform_home', ['app' => config('app.name')])]];
@endphp
<x-central::layout :title="$title" page="site-error" noindex :static="$static">
    @include('content::central.errors._body', [
        'code' => null,
        'icon' => \App\Shared\Http\ErrorPages::icon($code),
        'label' => $code,
        'title' => $title,
        'text' => $text,
        'primary' => $primary,
        'secondary' => $secondary,
        'links' => $links,
    ])
</x-central::layout>
