{{--
    Souqify section heading: bold title at the start, "view all products →" (v1) or "see all"
    (v2–v6) at the end. tone: dark (on the page) | light (on a coloured band). center: the
    v2 / v3 "Shop by Category" / Best Seller title centred without a link. subtitle: optional
    line from the store's page builder (VEN-032).
--}}
@props(['title', 'more' => null, 'tone' => 'dark', 'center' => false, 'id' => null, 'subtitle' => null])
@php($v1 = app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme()->variant <= 1)
<div {{ $attributes->class(['sq-heading', 'sq-heading-light' => $tone === 'light', 'justify-center text-center' => $center]) }} data-reveal="fade-up">
    @if ($subtitle)
        <div class="grid min-w-0 gap-1">
            <h2 @if ($id) id="{{ $id }}" @endif class="sq-heading-title">{{ $title }}</h2>
            <p class="sq-heading-subtitle text-sm opacity-75">{{ $subtitle }}</p>
        </div>
    @else
        <h2 @if ($id) id="{{ $id }}" @endif class="sq-heading-title">{{ $title }}</h2>
    @endif
    @if ($more && ! $center)
        <a href="{{ $more }}" class="sq-see-all">{{ $v1 ? __st('souqify.home.view_all') : __st('souqify.home.see_all') }}@if ($v1)<span class="sq-ico sq-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span>@endif</a>
    @endif
</div>
