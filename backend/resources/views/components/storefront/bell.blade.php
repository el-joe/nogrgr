{{--
    Notifications bell of the phone / tablet top bars (storefront shell spec, section 4).
    Guest: no badge, opens the account login. Signed in: the notifications page, with the
    unread count (cached per customer, CustomerUnreadCounter; "9+" above 9). No query for guests.
    look: topbtn (round bordered title-bar button) | head (theme bar button, styled by the bar
    through --sf-hbtn-*). Counts refresh on page load (customer rows are not broadcast).
--}}
@props(['look' => 'topbtn'])
@php
    $customer = auth('customer')->user();
    $signedIn = $customer instanceof \App\Modules\Identity\Models\Customer;
    $route = $signedIn ? 'storefront.account.inbox' : 'storefront.account.login';
    $count = $signedIn ? app(\App\Modules\Notifications\Support\CustomerUnreadCounter::class)->count($customer) : 0;
    $label = $count > 0 ? __st('shell.notifications_unread', ['count' => (string) $count]) : __st('shell.notifications');
@endphp
@if (Route::has($route))
    <a href="{{ route($route) }}" {{ $attributes->class(['sf-bell mo-press', 'sf-topbtn' => $look === 'topbtn', 'sf-hbtn' => $look === 'head']) }} aria-label="{{ $label }}" data-inbox-bell @if (request()->routeIs('storefront.account.inbox')) aria-current="page" @endif>
        <x-ui::icon name="bell" :size="20" />
        <span class="sf-bell-count" dir="ltr" data-inbox-count @if ($count === 0) hidden @endif aria-hidden="true">{{ $count > 9 ? '9+' : $count }}</span>
    </a>
@endif
