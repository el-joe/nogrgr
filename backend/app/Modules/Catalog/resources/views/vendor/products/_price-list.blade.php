{{--
    Price list modal body (VEN-010a, decision #206; old "Product Sell Prices" / "Variant Sell
    Prices"): a legend, the product table and one collapsible table per central variant, each
    with a row per selling country + the "Default (no country)" fallback row:
    Country | Cost price | Profit (type + value) | Sale price | Fixed shipping | Customer price.
    Editing a profit re-prices the rows live through the pricing preview route (POST, sheet=1,
    Commerce\Pricing); Save sends only the changed rows (PUT price-list.update). USD only.
    Behaviour: panels/vendor/price-sheet.js. Data: $product, $view, $sections (list<PriceListSection>).
--}}
@php
    $canManage = (bool) auth('vendor')->user()?->can('catalog.products.manage');
    $productSection = $sections[0] ?? null;
    $variantSections = array_slice($sections, 1);
    $noCountries = $productSection !== null && count($productSection->rows) === 1;
@endphp
<form id="price-list-form" class="vnd-price-sheet grid gap-5" novalidate
    data-price-sheet
    data-modal-title="{{ __('catalog::vendor.price_list.title') }}"
    data-modal-subtitle="{{ "\u{2068}".\Illuminate\Support\Str::limit($view->name, 90)."\u{2069}" }} · {{ __('catalog::vendor.price_list.currency_note') }}"
    data-preview-url="{{ vendor_route('catalog.products.pricing.preview', ['product' => $product->id]) }}"
    data-save-url="{{ vendor_route('catalog.products.price-list.update', ['product' => $product->id]) }}"
    @if (! $canManage) data-readonly @endif>
    @if ($productSection === null)
        <x-ui::empty-state compact icon="tag" :title="__('catalog::vendor.price_list.empty_title')" :description="__('catalog::vendor.products.no_countries')" />
    @else
        <div class="vnd-price-legend grid gap-2 rounded-[12px] p-4 text-[13px]">
            <ul class="grid gap-x-6 gap-y-1.5 sm:grid-cols-2 xl:grid-cols-3">
                @foreach (['cost', 'profit', 'sale', 'shipping', 'customer'] as $term)
                    <li class="flex gap-2"><span class="vnd-price-legend-dot mt-[7px] size-1.5 shrink-0 rounded-full" data-term="{{ $term }}" aria-hidden="true"></span><span>{{ __('catalog::vendor.price_list.legend_'.$term) }}</span></li>
                @endforeach
                <li class="flex gap-2"><span class="vnd-price-legend-dot mt-[7px] size-1.5 shrink-0 rounded-full" data-term="fallback" aria-hidden="true"></span><span>{{ __('catalog::vendor.price_list.fallback_hint') }}</span></li>
            </ul>
        </div>

        @if ($noCountries)
            <div class="flex items-start gap-3 rounded-[12px] bg-info-bg p-4 text-sm text-info" role="status">
                <x-ui::icon name="globe" :size="18" class="mt-0.5 shrink-0" />
                <div class="grid gap-1">
                    <p class="font-medium">{{ __('catalog::vendor.price_list.no_countries_title') }}</p>
                    <p>{{ __('catalog::vendor.price_list.no_countries_hint') }}</p>
                    @if (auth('vendor')->user()?->can('settings.countries.view'))
                        <a class="font-medium underline underline-offset-2" href="{{ vendor_route('settings.countries.edit') }}">{{ __('catalog::vendor.price_list.countries_link') }}</a>
                    @endif
                </div>
            </div>
        @endif

        <section class="grid gap-3" aria-labelledby="price-sheet-product">
            <h3 id="price-sheet-product" class="vnd-price-heading text-base font-semibold">{{ __('catalog::vendor.price_list.product_prices') }}</h3>
            @include('catalog::vendor.products._price-list-table', ['section' => $productSection, 'canManage' => $canManage, 'multiVariant' => false])
        </section>

        @if ($variantSections !== [])
            <section class="grid gap-3" aria-labelledby="price-sheet-variants">
                <div class="grid gap-1">
                    <h3 id="price-sheet-variants" class="vnd-price-heading text-base font-semibold">{{ __('catalog::vendor.price_list.variant_prices') }}</h3>
                    <p class="text-[13px] text-ink-muted">{{ __('catalog::vendor.price_list.variant_prices_hint') }}</p>
                </div>
                @foreach ($variantSections as $section)
                    <details class="vnd-price-variant group/variant rounded-[12px]" @if ($loop->first) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-3 p-3 sm:p-4">
                            <span class="vnd-price-thumb grid size-12 shrink-0 place-items-center overflow-hidden rounded-[8px]">
                                @if ($section->imageUrl)
                                    <img src="{{ $section->imageUrl }}" alt="" class="size-full object-contain" loading="lazy" decoding="async">
                                @else
                                    <x-ui::icon name="image" :size="20" />
                                @endif
                            </span>
                            <span class="grid min-w-0 flex-1 gap-0.5">
                                <span class="vnd-price-heading truncate text-sm font-semibold" dir="auto">{{ $section->label }}</span>
                                <span class="flex min-w-0 flex-wrap gap-x-3 gap-y-0.5 text-xs text-ink-muted">
                                    @if ($section->sku)<span class="max-w-full truncate" title="{{ $section->sku }}">{{ __('catalog::vendor.price_list.sku', ['sku' => $section->sku]) }}</span>@endif
                                    <span dir="ltr">{{ __('catalog::vendor.price_list.weight', ['grams' => number_format($section->weightGrams)]) }}</span>
                                </span>
                            </span>
                            <span class="vnd-price-cost-chip shrink-0 rounded-full px-3 py-1 text-xs font-medium" dir="ltr" data-section-cost="{{ $section->key }}">{{ __('catalog::vendor.price_list.variant_cost', ['price' => $section->cost->format()]) }}</span>
                            <x-ui::icon name="chevron-down" :size="18" class="shrink-0 text-ink-muted transition-transform duration-200 group-open/variant:rotate-180" />
                        </summary>
                        <div class="px-3 pb-3 sm:px-4 sm:pb-4">
                            @include('catalog::vendor.products._price-list-table', ['section' => $section, 'canManage' => $canManage, 'multiVariant' => count($variantSections) > 1])
                        </div>
                    </details>
                @endforeach
            </section>
        @endif
    @endif
</form>
