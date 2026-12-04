{{--
    Account › Browsing history (Ecommet account menu, 1:1833): products the customer opened, newest first;
    remove one, clear all. Inputs: $cards (list of ['card' => ProductCardData, 'viewed_at']), $total, $seo.
--}}
<x-sf::account.layout :title="__st('menu.history.title')" active="history" page="history" :seo="$seo">
    @if ($total > 0)
        <div class="flex justify-end">
            <form method="POST" action="{{ route('storefront.account.history.clear') }}" data-confirm="{{ __st('menu.history.clear_confirm') }}">
                @csrf @method('DELETE')
                <button type="submit" class="sf-btn sf-btn-outline min-h-9 px-4 text-xs"><x-ui::icon name="trash" :size="16" />{{ __st('menu.history.clear') }}</button>
            </form>
        </div>
    @endif

    <div class="eco-card-grid lg:[grid-template-columns:repeat(4,minmax(0,1fr))]" data-reveal-stagger>
        @foreach ($cards as $row)
            @php $card = $row['card']; @endphp
            <article class="sf-card group flex flex-col overflow-hidden" data-reveal="fade-up" data-product="{{ $card->id }}">
                <a href="{{ $card->url }}" class="relative block aspect-square overflow-hidden bg-[#f6f6f6]">
                    @if ($card->image)
                        <img src="{{ $card->image }}" alt="{{ $card->name }}" width="300" height="300" loading="lazy" decoding="async" class="size-full object-contain bg-media transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none">
                    @else
                        <span class="grid size-full place-items-center text-sf-muted"><x-ui::icon name="image" :size="40" /></span>
                    @endif
                </a>
                <div class="flex flex-1 flex-col gap-1 p-2.5">
                    <a href="{{ $card->url }}" class="truncate text-sm font-medium leading-5 text-sf-ink hover:underline" title="{{ $card->name }}">{{ $card->name }}</a>
                    <p class="flex flex-wrap items-baseline gap-x-1.5 whitespace-nowrap">
                        <span class="text-sm font-medium text-sf-accent">{{ $card->price }}</span>
                        @if ($card->compare)<span class="text-[11px] text-sf-muted line-through">{{ $card->compare }}</span>@endif
                    </p>
                    <div class="mt-auto flex items-center justify-between gap-2 pt-1">
                        <p class="text-[11px] text-sf-muted">{{ __st('menu.history.viewed', ['date' => $row['viewed_at']->translatedFormat('M d')]) }}</p>
                        <form method="POST" action="{{ route('storefront.account.history.destroy', $card->id) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="grid size-8 shrink-0 place-items-center rounded-full text-sf-danger transition hover:bg-sf-danger-bg" aria-label="{{ __st('menu.history.remove', ['name' => $card->name]) }}"><x-ui::icon name="trash" :size="18" /></button>
                        </form>
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    @if ($total === 0)
        <x-sf::order.empty icon="clock" :title="__st('menu.history.empty_title')" :text="__st('menu.history.empty_text')" :action="__st('menu.history.empty_action')" :href="Route::has('storefront.home') ? route('storefront.home') : null" data-reveal="fade-up" />
    @endif
</x-sf::account.layout>
