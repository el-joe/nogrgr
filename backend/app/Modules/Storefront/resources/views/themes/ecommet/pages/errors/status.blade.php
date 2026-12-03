{{--
    Ecommet: any other 4xx on a store host (400 / 401 / 405 / 410 / 413 / 429 …, decision #204)
    inside the store header, footer and bottom menu, laid out like the themed 404 (Storefront
    additions): icon disc, small code, title, plain-words text, primary + secondary action.
    Inputs: $code, optional $retryAfter (?Carbon, 429).
--}}
@php
    $code = (string) $code;
    $key = \App\Shared\Http\ErrorPages::textKey($code);
    $retryAfter ??= null;
    $title = __st('errors.'.$key.'.title');
    $body = $key === '429' && $retryAfter !== null
        ? __st('errors.429.wait', ['seconds' => max(1, (int) ceil(now()->diffInSeconds($retryAfter, true)))])
        : __st('errors.'.$key.'.body');
    $previous = \App\Shared\Http\SafeRedirect::target(request()->headers->get('referer'), request());
    $current = request()->isMethod('GET') ? request()->fullUrl() : route('storefront.home');
    [$primary, $secondary] = match ($key) {
        '401' => [[route('storefront.account.login'), __st('errors.sign_in')], [route('storefront.home'), __st('errors.back_home')]],
        '429' => [[$current, __st('errors.try_again')], [route('storefront.home'), __st('errors.back_home')]],
        default => [[route('storefront.home'), __st('errors.back_home')], $previous !== null && $previous !== request()->fullUrl() ? [$previous, __st('errors.go_back')] : [route('storefront.best-sellers'), __st('errors.404.continue')]],
    };
@endphp
<x-sf::layout :title="$title" page="not-found" :seo="app(\App\Modules\Storefront\Services\Seo\StorefrontSeo::class)->page($title, null, index: false)">
    <div class="eco-container pb-16 pt-12 lg:pt-20">
        <div class="mx-auto grid max-w-[480px] justify-items-center gap-4 text-center" data-reveal="fade-up" data-error-code="{{ $code }}">
            <span class="grid size-[72px] place-items-center rounded-full bg-sf-accent-subtle text-eco-red" aria-hidden="true"><x-ui::icon :name="\App\Shared\Http\ErrorPages::icon($code)" :size="32" /></span>
            <p class="text-xs font-medium tracking-wide text-sf-muted">{{ __st('errors.code', ['code' => $code]) }}</p>
            <h1 class="text-2xl font-semibold text-sf-ink lg:text-[28px]">{{ $title }}</h1>
            <p class="text-sm leading-6 text-sf-muted">{{ $body }}</p>
            <div class="mt-2 flex flex-wrap justify-center gap-3">
                <a href="{{ $primary[0] }}" class="sf-btn sf-btn-cta mo-press min-w-[120px] rounded-full px-6">{{ $primary[1] }}</a>
                <a href="{{ $secondary[0] }}" class="sf-btn sf-btn-outline mo-press min-w-[100px] rounded-full px-6">{{ $secondary[1] }}</a>
            </div>
        </div>
    </div>
</x-sf::layout>
