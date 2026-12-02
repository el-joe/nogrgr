{{--
    Account block of the phone / tablet home bars that used to greet ("Welcome", "Hi, name"):
    storefront shell spec, section 4 (client item 12). Default avatar (customers have no photo)
    + "Login / Register" for guests (account login; register is linked from there), or the
    customer's name linking to the account. The `sub` slot is the theme's second line (delivery
    place), shown to signed-in customers only. tone: light (text on a coloured bar) | dark.
--}}
@props(['tone' => 'dark'])
@php
    $customer = auth('customer')->user();
    $signedIn = $customer instanceof \App\Modules\Identity\Models\Customer;
    $route = $signedIn ? 'storefront.account.profile' : 'storefront.account.login';
    $href = Route::has($route) ? route($route) : null;
    $tag = $href ? 'a' : 'span';
@endphp
<div {{ $attributes->class(['sf-acct', 'sf-acct-light' => $tone === 'light', 'is-guest' => ! $signedIn]) }}>
    <{{ $tag }} @if ($href) href="{{ $href }}" tabindex="-1" @endif class="sf-acct-avatar" aria-hidden="true">
        <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/images/storefront/avatar-default.svg') }}" alt="" width="44" height="44" decoding="async">
    </{{ $tag }}>
    <div class="sf-acct-text">
        <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="sf-acct-name mo-press" @if ($signedIn) aria-label="{{ __st('shell.account') }}: {{ $customer->name }}" @endif>
            @if ($signedIn)
                <bdi class="truncate">{{ $customer->name }}</bdi>
            @else
                <span class="truncate">{{ __st('shell.login_register') }}</span><x-ui::icon name="chevron-right" :size="16" class="shrink-0 rtl:-scale-x-100" />
            @endif
        </{{ $tag }}>
        @if ($signedIn && isset($sub))
            {{ $sub }}
        @endif
    </div>
</div>
