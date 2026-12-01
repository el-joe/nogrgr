{{--
    Select markets modal body (VEN-015a, Tenant Panel Layout 12:14756, 566 wide) and its
    already-added state (VEN-015b, 12:14923):
      editing — "All Countries" (globe) toggle; "Select Countries" Medium 20; per chosen
        country a #FFF1E6 r93 chip with a remove button and the four placements (trending /
        Flash sale / New in / Category, 16 Medium, checked = #FD6F04); search field #F5F5F5
        r12; country list #EFEFEF r12 (checkbox · flag · name Bold 16); Save 177 × 56 r12.
      added — "Markets added in" + hint, chips with the placements read-only, then
        "Create ad" (AI Advertising Studio; "Open my products" without it) + outline
        "Edit markets".
    Data: $product, $countries (store countries allowed for it), $markets (country id => StoreProductMarket), $editing, $canManage.
--}}
@php
    $placements = \App\Modules\Catalog\Enums\MarketPlacement::cases();
    $storeProductId = $markets->first()?->store_product_id;
    $image = $product->primaryImageUrl('card') ?? $product->media->first()?->url();
@endphp
<div class="vnd-markets grid gap-6" data-markets data-modal-title="{{ __('catalog::vendor.opportunities.markets_title') }}" data-modal-subtitle="{{ __('catalog::vendor.opportunities.markets_subtitle') }}">
    @if ($countries->isEmpty())
        <x-ui::empty-state compact icon="globe" :description="__('catalog::vendor.products.no_countries')" />
    @elseif (! $editing)
        <div class="grid gap-2 leading-[1.5]">
            <h3 class="text-xl font-medium text-ink">{{ __('catalog::vendor.opportunities.added_in') }}</h3>
            <p class="text-base text-ink-muted">{{ __('catalog::vendor.opportunities.added_in_hint') }}</p>
        </div>
        <ul class="grid gap-3">
            @foreach ($markets as $countryId => $market)
                @php($country = $countries->firstWhere('id', $countryId))
                <li class="grid gap-2">
                    <span class="vnd-market-chip w-fit">{{ $country?->name ?? '#'.$countryId }}</span>
                    <div class="flex flex-wrap gap-x-5 gap-y-2" role="group" aria-label="{{ $country?->name }}">
                        @foreach ($placements as $placement)
                            @php($on = $market->has($placement))
                            <span @class(['vnd-market-placement inline-flex shrink-0 items-center gap-2 whitespace-nowrap text-base font-medium', 'is-on' => $on]) role="checkbox" aria-checked="{{ $on ? 'true' : 'false' }}" aria-disabled="true">
                                <span class="vnd-market-box shrink-0" aria-hidden="true">@if ($on)<x-ui::icon name="check" :size="14" />@endif</span>
                                <span>{{ $placement->label() }}</span>
                            </span>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($storeProductId !== null)
                <button type="button" class="vnd-card-cta" data-ad-studio-open data-studio-only data-product-id="{{ $storeProductId }}" data-product-name="{{ $product->name }}" data-product-image="{{ $image }}" hidden>{{ __('catalog::vendor.opportunities.create_ad') }}</button>
            @endif
            <a href="{{ vendor_route('catalog.products.index') }}" class="vnd-card-cta" data-studio-fallback>{{ __('catalog::vendor.opportunities.go_products') }}</a>
            @if ($canManage)
                <button type="button" class="vnd-cta vnd-cta-outline h-14 rounded-[12px]" data-remote-modal="markets-modal" data-url="{{ vendor_route('catalog.opportunities.markets', ['central' => $product->id, 'edit' => 1]) }}">{{ __('catalog::vendor.opportunities.edit_markets') }}</button>
            @endif
        </div>
    @else
        <form method="POST" action="{{ vendor_route('catalog.opportunities.markets.store', ['central' => $product->id]) }}" class="grid gap-6" data-ajax data-markets-form novalidate>
            @csrf
            <label class="inline-flex w-fit cursor-pointer items-center gap-2 text-base font-bold text-ink">
                <input type="checkbox" name="all_countries" value="1" class="ui-check" data-markets-all>
                <x-ui::icon name="globe" :size="24" />{{ __('catalog::vendor.opportunities.all_countries') }}
            </label>
            <div class="grid gap-3">
                <h3 class="text-xl font-medium leading-[1.5] text-ink">{{ __('catalog::vendor.opportunities.select_countries') }}</h3>
                <div class="grid gap-3 empty:hidden" data-markets-selected>
                    @foreach ($countries as $country)
                        @php($market = $markets->get($country->id))
                        <fieldset class="grid gap-2" data-market-row="{{ $country->id }}" @if (! $market) hidden @endif>
                            <legend class="vnd-market-chip mb-2 inline-flex items-center gap-1">{{ $country->name }}
                                <button type="button" class="grid size-[18px] place-items-center rounded-full bg-surface text-danger" data-market-remove="{{ $country->id }}" aria-label="{{ __('catalog::vendor.opportunities.remove_country', ['country' => $country->name]) }}"><x-ui::icon name="x-circle" :size="12" /></button>
                            </legend>
                            <div class="flex flex-wrap gap-x-5 gap-y-2">
                                @foreach ($placements as $placement)
                                    <x-ui::checkbox class="vnd-market-option" :name="'placements['.$country->id.'][]'" :value="$placement->value" :label="$placement->label()" :checked="$market?->has($placement) ?? false" />
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <div class="flex h-12 items-center gap-2 rounded-[12px] bg-[var(--vnd-box)] px-4">
                    <x-ui::icon name="search" :size="24" class="text-ink-muted" />
                    <label for="markets-search-{{ $product->id }}" class="sr-only">{{ __('catalog::vendor.opportunities.search_countries') }}</label>
                    <input id="markets-search-{{ $product->id }}" type="search" class="h-full min-w-0 flex-1 bg-transparent text-base text-ink outline-none placeholder:text-ink-muted" placeholder="{{ __('catalog::vendor.opportunities.search_countries') }}" data-markets-search autocomplete="off">
                </div>
                <ul class="grid max-h-[228px] overflow-y-auto overscroll-contain rounded-[12px] bg-[#EFEFEF] px-4 py-2 dark:bg-[var(--vnd-box)]" data-markets-list>
                    @foreach ($countries as $country)
                        <li data-market-option data-name="{{ \Illuminate\Support\Str::lower($country->name.' '.$country->iso2) }}">
                            <label class="flex min-h-14 cursor-pointer items-center gap-3 text-base font-bold text-ink">
                                <input type="checkbox" name="countries[]" value="{{ $country->id }}" class="ui-check" @checked($markets->has($country->id)) data-market-country>
                                <span class="text-2xl leading-none" aria-hidden="true">{{ $country->flag }}</span>{{ $country->name }}
                            </label>
                        </li>
                    @endforeach
                    <li data-markets-none hidden class="py-3 text-sm text-ink-muted">{{ __('catalog::vendor.opportunities.no_country_match') }}</li>
                </ul>
            </div>
            @if ($canManage)
                <button type="submit" class="vnd-card-cta sm:w-[177px]">{{ __('catalog::vendor.save') }}</button>
            @endif
        </form>
    @endif
</div>
