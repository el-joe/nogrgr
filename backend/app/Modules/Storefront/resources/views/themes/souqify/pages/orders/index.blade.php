{{--
    Souqify order history (Figma 1:75734 / m 1:77130, empty 1:76132 / m 1:77298), one view for
    all six variants, with the Elora list's data and actions: search + status filters (GET),
    view, track, cancel (2-step modal), reorder, review (modal), pager. Orders by UUID; amounts
    in the display currency. Phones show the Figma card with "View" and a small action row.
    Inputs: $rows (AccountOrderPages rows), $page, $tab, $tabs, $search, $seo.
--}}
@php
    use App\Modules\Storefront\Services\Account\AccountOrderPages;
    $money = fn ($amount) => AccountOrderPages::money($amount);
    $shop = Route::has('storefront.home') ? route('storefront.home') : null;
    $statusUrl = fn (string $key) => route('storefront.orders.index', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $search]));
    $json = static fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
@endphp
<x-sf::souqify.inner.account.layout :title="__st('orders.title')" :current="__st('account.nav.orders')" page="orders" :seo="$seo" :order-tab="$tab">
    <div class="sqa-tools">
        <form method="GET" action="{{ route('storefront.orders.index') }}" role="search" class="sqa-search sqa-search-orders" data-orders-search>
            @if ($tab !== 'all')<input type="hidden" name="status" value="{{ $tab }}">@endif
            <label for="sqa-orders-q" class="sr-only">{{ __st('orders.search_label') }}</label>
            <input id="sqa-orders-q" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __st('orders.search_placeholder') }}" autocomplete="off" enterkeyhint="search">
            <button type="submit" aria-label="{{ __st('orders.search_label') }}"><span class="sqa-ico sqa-ico-search-lg" aria-hidden="true"></span></button>
        </form>
        <nav class="sqa-strip" aria-label="{{ __st('orders.filters_label') }}" data-elo-drag>
            @foreach ($tabs as $key)
                <a href="{{ $statusUrl($key) }}" class="mo-press" @if ($tab === $key) aria-current="page" @endif>{{ __st('orders.tabs.'.$key) }}</a>
            @endforeach
        </nav>
    </div>

    @if ($rows !== [])
        <div class="sqa-orders" data-reveal-stagger>
            @foreach ($rows as $order)
                @php
                    $first = $order['items'][0] ?? null;
                    $more = max(count($order['items']) - 1, 0);
                    $detail = route('storefront.orders.show', $order['uuid']);
                    $reviewItems = collect($order['items'])->where('reviewable', true)->map(fn ($item) => ['id' => $item['id'], 'name' => $item['name'], 'image' => $item['image_url'], 'variant' => $item['variant']])->values();
                @endphp
                <article class="sqa-order" data-reveal="fade-up" data-order-card="{{ $order['uuid'] }}">
                    <header class="sqa-order-head">
                        <div class="min-w-0">
                            <h2 dir="ltr">{{ $order['number'] }}</h2>
                            <p>{{ $order['placed']?->translatedFormat('M j, Y') }}</p>
                        </div>
                        <x-sf::souqify.inner.account.status :tone="$order['tone']" data-order-status>{{ $order['status_label'] }}</x-sf::souqify.inner.account.status>
                    </header>
                    <div class="sqa-order-body">
                        <a href="{{ $detail }}" class="sqa-order-item">
                            <x-sf::souqify.inner.account.thumbs :images="collect($order['items'])->pluck('image_url')->all()" />
                            <span class="sqa-order-text">
                                <span class="sqa-order-name" dir="auto">{{ $first['name'] ?? '' }}</span>
                                <span class="sqa-order-meta">{{ $order['payment_label'] ?? __st('orders.item_count', ['count' => $order['items_count']]) }}@if ($more) · {{ __st('elora_pages.account.more_items', ['count' => $more]) }}@endif</span>
                                <span class="sqa-order-price">{{ $money($order['totals']['grand_total']) }}</span>
                            </span>
                        </a>
                        <a href="{{ $detail }}" class="sqa-order-view" aria-label="{{ __st('orders.view_details') }} {{ $order['number'] }}"><span class="sqa-ico sqa-ico-eye" aria-hidden="true"></span>{{ __st('souqify_pages.orders.view') }}</a>
                    </div>
                    <div class="sqa-order-actions">
                        <a href="{{ $detail }}" class="sqa-act sqa-act-view mo-press">{{ __st('orders.view_details') }}<span class="sqa-ico sqa-ico-chevron rtl:-scale-x-100" aria-hidden="true"></span></a>
                        @if ($order['trackable'])
                            <a href="{{ route('storefront.orders.tracking', $order['uuid']) }}" class="sqa-act mo-press"><span class="sqa-ico sqa-ico-track" aria-hidden="true"></span>{{ __st('elora_pages.account.track') }}</a>
                        @endif
                        @if ($order['cancellable'])
                            <button type="button" class="sqa-act sqa-act-danger mo-press" data-sheet-open="sf-cancel-order" data-cancel-order="{{ $json(['url' => route('store-api.v1.orders.cancel', $order['uuid']), 'number' => $order['number'], 'paid' => $order['payment_status'] === 'paid' ? $money($order['totals']['grand_total']) : null]) }}"><span class="sqa-ico sqa-ico-trash" aria-hidden="true"></span>{{ __st('orders.cancel') }}</button>
                        @endif
                        <button type="button" class="sqa-act mo-press" data-reorder="{{ $json(collect($order['items'])->map(fn ($item) => ['store_product_id' => $item['store_product_id'], 'variant_id' => $item['variant_id'], 'quantity' => $item['quantity'], 'name' => $item['name']])->values()) }}">{{ __st('orders.reorder') }}</button>
                        @if ($reviewItems->isNotEmpty())
                            <button type="button" class="sqa-act mo-press" data-sheet-open="sf-write-review" data-review="{{ $json(['url' => route('store-api.v1.orders.items.review', ['order' => $order['uuid'], 'item' => '__ITEM__']), 'items' => $reviewItems]) }}">{{ __st('orders.write_review') }}</button>
                        @else
                            <button type="button" class="sqa-act sqa-act-off" disabled title="{{ __st('souqify_pages.orders.no_review') }}">{{ __st('orders.write_review') }}</button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <x-sf::order.pagination :page="$page" />
    @elseif (filled($search))
        <x-sf::souqify.inner.account.empty :title="__st('orders.no_results_title')" :text="__st('orders.no_results_text')" :action="__st('orders.clear_search')" :href="route('storefront.orders.index', array_filter(['status' => $tab === 'all' ? null : $tab]))" data-reveal="fade-up" />
    @else
        <x-sf::souqify.inner.account.empty :title="__st('souqify_pages.orders.empty_title')" :text="__st('souqify_pages.orders.empty_body')" :action="__st('souqify_pages.cart.continue')" :href="$shop" data-reveal="fade-up" />
    @endif

    <x-sf::order.cancel-modal />
    <x-sf::order.review-modal />
</x-sf::souqify.inner.account.layout>
