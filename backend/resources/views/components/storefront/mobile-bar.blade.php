{{--
    Mobile app bar of the account / auth frames (Elora, Souqify): back · title · language · bell · cart ·
    search. The end group is the action area: page actions first, search always last (shell spec, sections 3 and 4).
    :cart="false" when the family's bottom menu already has the cart (Elora): every action appears once per view.
--}}
@props(['title', 'back' => null, 'cart' => true])
<div class="flex h-14 items-center gap-3 border-b border-sf-border bg-white px-4">
    @if ($back)
        <a href="{{ $back }}" class="grid size-8 place-items-center text-sf-ink" aria-label="{{ __st('shell.back') }}"><x-ui::icon name="chevron-left" :size="22" class="rtl:-scale-x-100" /></a>
    @endif
    <p class="min-w-0 flex-1 truncate text-lg font-semibold text-sf-ink">{{ $title }}</p>
    <div class="flex shrink-0 items-center gap-2">
        <x-sf::top-language />
        <x-sf::bell />
        @if ($cart)
            <x-sf::header.cart compact class="mx-1" />
        @endif
        <x-sf::search-button />
    </div>
</div>
