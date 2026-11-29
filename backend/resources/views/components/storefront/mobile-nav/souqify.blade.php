{{--
    Souqify phone tab bar (Figma "Mobile Nav bar" m 1:78201): 80px white bar, icon + label, the
    active tab on an accent rounded square with white icon and label; the Offers flame keeps its
    own colours. Icons: local Figma exports (images/souqify/tabbar); cart count on the cart tab.
--}}
@props(['items' => [], 'active' => null])
<nav class="sq-tabbar fixed inset-x-0 bottom-0 z-40 pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="{{ __st('shell.mobile.label') }}">
    <ul class="flex h-20 items-center justify-between px-[9px]" role="list">
        @foreach ($items as $key => $item)
            <li>
                <a href="{{ route($item['route']) }}" @class(['sq-tab mo-press', 'is-active' => $active === $key]) @if ($active === $key) aria-current="page" @endif>
                    <span class="relative grid size-6 place-items-center">
                        @if (in_array($key, ['home', 'favorites', 'offers', 'orders', 'account'], true))
                            <span class="sq-ico sq-ico-tab-{{ $key }}" aria-hidden="true"></span>
                        @else
                            <x-ui::icon :name="$item['icon']" :size="24" />
                        @endif
                        @if ($key === 'cart')<span data-cart-count class="absolute -end-2 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-sf-accent px-1 text-[10px] text-white" hidden>0</span>@endif
                    </span>
                    {{ __st($item['label']) }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
<div class="h-20 lg:hidden" aria-hidden="true"></div>
