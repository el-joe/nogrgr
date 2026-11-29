{{--
    Souqify filter form (Figma 1:75534 sidebar; the phone sheet uses the same groups): the
    category block ("Style"), price range slider, colour swatches, sizes in two columns and
    rating stars are drawn open; every other group is an accordion. Same filters, names and
    behaviour as the Elora listing (FilterGroups, "Show more", facet search, exclusive
    availability). A GET form on the listing URL (works without JS): the sidebar applies
    each change at once (data-sq-autosubmit), the sheet keeps "show (n result)" + "reset".
    Inputs: $query, $result, $mode (sidebar|sheet), $category, $title, $kind, $upUrl.
--}}
@use('App\Modules\Storefront\Enums\ListingKind')
@use('App\Modules\Storefront\Support\Listing\FilterGroups')
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ListingQuery $query */
    $facets = $result->facets;
    $sheet = ($mode ?? 'sidebar') === 'sheet';
    $id = $sheet ? 'sqp-fs' : 'sqp-fb';
    $category ??= null;
    $upUrl ??= null;
    $context = app(\App\Modules\Storefront\Services\StorefrontContext::class);
    $rate = (float) ($context->currency()->rate ?? 1);
    $rate = $rate > 0 ? $rate : 1;
    $keep = array_filter([
        'q' => $query->term,
        'flash_sale' => $query->saleKey,
        'sort' => $query->sort !== $kind->defaultSort() ? $query->sort->value : null,
        'period' => $kind === ListingKind::BestSelling && $query->period?->value !== 30 ? $query->period?->value : null,
    ]);
    $resetUrl = url()->current().($keep ? '?'.http_build_query($keep) : '');
    /* Quick-pill filters without a control on this page travel along. */
    $hidden = $keep + array_filter(['added' => $kind !== ListingKind::NewIn ? $query->addedWithinDays : null, 'discount' => $kind !== ListingKind::Offers ? $query->minDiscount : null]);

    /* Price slider, in whole units of the display currency. */
    $bounds = $facets['price_bounds'] ?? null;
    $priceLo = $bounds ? (int) floor($bounds[0] / 100 * $rate) : 0;
    $priceHi = $bounds ? (int) ceil($bounds[1] / 100 * $rate) : 0;
    $asUnit = static fn (?string $input, ?int $minor, int $default): int => $input !== null ? (int) round((float) $input) : ($minor !== null ? (int) round($minor / 100 * $rate) : $default);
    $priceFrom = max($priceLo, min($priceHi, $asUnit($query->minInput, $query->priceMin, $priceLo)));
    $priceTo = max($priceFrom, min($priceHi, $asUnit($query->maxInput, $query->priceMax, $priceHi)));
    $money = static fn (int $units): string => $context->formatMoney((int) round($units * 100 / $rate));

    /* Design order: price, colours, size, rating; the other groups keep the shared order. */
    $groups = collect(FilterGroups::order($facets['options']))
        ->sortBy(static fn (array $group): int => ['price' => 0, 'color' => 1, 'size' => 2, 'rating' => 3][$group['key']] ?? 4)
        ->values();
@endphp
<form method="GET" action="{{ url()->current() }}" @class(['sqp-form', 'sqp-form-sheet' => $sheet]) data-filter-form data-sqp-form @if ($sheet) data-sqp-sheet-form @else data-sq-autosubmit @endif>
    @foreach ($hidden as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach

    @if ($category !== null || $facets['categories'] !== [])
        <details class="sqp-group" data-sqp-group="category" open>
            <summary><span>{{ __st('catalog.filters.category') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span></summary>
            <div class="sqp-group-body">
                @if ($category !== null && ! $sheet)
                    {{-- The open category, ticked; unticking goes one level up. --}}
                    <a href="{{ $upUrl }}" class="sqp-check sqp-check-current" aria-current="page"><span class="sqp-box" aria-hidden="true"></span><span class="sqp-check-name">{{ $title }}</span></a>
                @endif
                @foreach ($facets['categories'] as $index => $option)
                    <label class="sqp-check" @if ($index >= FilterGroups::VISIBLE && ! in_array($option['id'], $query->categoryIds, true)) data-more @endif><input type="checkbox" name="cat[]" value="{{ $option['id'] }}" @checked(in_array($option['id'], $query->categoryIds, true))><span class="sqp-check-name" title="{{ $option['name'] }}" dir="auto">{{ $option['name'] }}</span><span class="sqp-count">{{ $option['count'] }}</span></label>
                @endforeach
                @if (count($facets['categories']) > FilterGroups::VISIBLE)
                    <div class="sqp-toggles"><button type="button" data-sqp-more>{{ __st('souqify_pages.listing.show_more') }}</button><button type="button" data-sqp-less hidden>{{ __st('souqify_pages.listing.show_less') }}</button></div>
                @endif
            </div>
        </details>
    @endif

    @foreach ($groups as $group)
        @switch($group['type'])
            @case('price')
                @if ($bounds && $priceHi > $priceLo)
                    <fieldset class="sqp-section" data-sqp-price data-currency="{{ $context->currencyCode() }}">
                        <legend>{{ __st('souqify_pages.listing.price_range') }}</legend>
                        <div class="sqp-range">
                            <span class="sqp-range-track" aria-hidden="true"><span></span></span>
                            <input type="range" name="min" min="{{ $priceLo }}" max="{{ $priceHi }}" step="1" value="{{ $priceFrom }}" aria-label="{{ __st('souqify_pages.listing.price_min', ['currency' => $context->currencyCode()]) }}">
                            <input type="range" name="max" min="{{ $priceLo }}" max="{{ $priceHi }}" step="1" value="{{ $priceTo }}" aria-label="{{ __st('souqify_pages.listing.price_max', ['currency' => $context->currencyCode()]) }}">
                        </div>
                        <div class="sqp-range-values"><output data-sqp-out="min">{{ $money($priceFrom) }}</output><output data-sqp-out="max">{{ $money($priceTo) }}</output></div>
                    </fieldset>
                @endif
                @break

            @case('options')
                @php
                    $attribute = $group['attribute'];
                    $selected = $query->options[$attribute['id']] ?? [];
                    $name = $attribute['name'];
                    $swatches = $attribute['swatches'] ?? null;
                @endphp
                @if ($swatches !== null && $swatches !== [])
                    <fieldset class="sqp-section">
                        <legend>{{ $name }}</legend>
                        {{-- Merged per colour; core/swatches.js adds every value of a merged colour. --}}
                        <div class="sf-swatch-grid sqp-swatches">
                            @foreach ($swatches as $swatch)
                                @php
                                    /* ListingQuery reads 20 values per attribute; more would only overflow the URL. */
                                    $swatch['values'] = array_slice($swatch['values'], 0, 20);
                                    $on = array_intersect($swatch['values'], $selected) !== [];
                                    $tip = $swatch['label'].' ('.$swatch['count'].')';
                                @endphp
                                <label class="sf-swatch-opt" title="{{ $tip }}">
                                    <input type="checkbox" class="sf-swatch-input" name="opt[{{ $attribute['id'] }}][]" value="{{ $swatch['values'][0] }}" @checked($on) aria-label="{{ $tip }}" @if (count($swatch['values']) > 1) data-swatch-values="{{ json_encode($swatch['values'], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}" data-swatch-name="opt[{{ $attribute['id'] }}][]" @endif>
                                    <x-sf::swatch :hex="$swatch['hex']" :label="$swatch['label']" :light="$swatch['light']" />
                                </label>
                                @if ($on)
                                    @foreach (array_slice($swatch['values'], 1) as $extra)
                                        @if (in_array($extra, $selected, true))<input type="hidden" name="opt[{{ $attribute['id'] }}][]" value="{{ $extra }}" data-swatch-extra>@endif
                                    @endforeach
                                @endif
                            @endforeach
                        </div>
                    </fieldset>
                @else
                    @php
                        $rows = FilterGroups::rows($attribute['values'], $selected);
                        $long = count($rows) > FilterGroups::VISIBLE;
                        $short = ! $long && collect($rows)->every(static fn (array $row): bool => mb_strlen($row['value']) <= 4);
                    @endphp
                    <details class="sqp-group" data-sqp-group="{{ $group['key'] }}" @if ($selected !== [] || $group['key'] === 'size') open @endif>
                        <summary><span>{{ $name }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span></summary>
                        <div @class(['sqp-group-body', 'sqp-group-short' => $short])>
                            @if ($long)
                                <label class="sr-only" for="{{ $id }}-s-{{ $attribute['id'] }}">{{ __st('souqify_pages.listing.facet_search', ['name' => $name]) }}</label>
                                <input id="{{ $id }}-s-{{ $attribute['id'] }}" type="search" class="sqp-field" placeholder="{{ __st('souqify_pages.listing.facet_search', ['name' => $name]) }}" data-sqp-search autocomplete="off">
                            @endif
                            @foreach ($rows as $row)
                                <label class="sqp-check" data-sqp-value="{{ mb_strtolower($row['value']) }}" @if ($row['more']) data-more @endif><input type="checkbox" name="opt[{{ $attribute['id'] }}][]" value="{{ $row['value'] }}" @checked($row['checked'])><span class="sqp-check-name" title="{{ $row['value'] }}" dir="auto">{{ $row['value'] }}</span>@unless ($short)<span class="sqp-count">{{ $row['count'] }}</span>@endunless</label>
                            @endforeach
                            @if ($long)
                                <p class="sqp-none" data-sqp-none hidden>{{ __st('souqify_pages.listing.facet_none') }}</p>
                                <div class="sqp-toggles"><button type="button" data-sqp-more>{{ __st('souqify_pages.listing.show_more') }}</button><button type="button" data-sqp-less hidden>{{ __st('souqify_pages.listing.show_less') }}</button></div>
                            @endif
                        </div>
                    </details>
                @endif
                @break

            @case('rating')
                <fieldset class="sqp-section">
                    <legend>{{ __st('souqify_pages.listing.rating_title') }}</legend>
                    <div class="grid gap-2">
                        @if ($query->minRating)
                            <label class="sqp-stars-row"><input type="radio" name="rating" value="" class="sr-only"><span>{{ __st('catalog.filters.any') }}</span></label>
                        @endif
                        @if ($kind === ListingKind::TopRated || $query->minRating === 5)
                            <label class="sqp-stars-row"><input type="radio" name="rating" value="5" class="sr-only" @checked($query->minRating === 5)><span class="sqp-stars" aria-hidden="true">@for ($i = 1; $i <= 5; $i++)<span class="sqp-star"></span>@endfor</span><span>{{ __st('catalog.filters.five_only') }}</span></label>
                        @endif
                        @foreach ($facets['stars'] as $stars => $count)
                            <label class="sqp-stars-row"><input type="radio" name="rating" value="{{ $stars }}" class="sr-only" @checked($query->minRating === $stars)><span class="sqp-stars" role="img" aria-label="{{ __st('catalog.card.stars', ['rating' => $stars]) }}">@for ($i = 1; $i <= 5; $i++)<span @class(['sqp-star', 'sqp-star-off' => $i > $stars])></span>@endfor</span><span>{{ __st('catalog.filters.and_up') }}</span><span class="sqp-count">{{ $count }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @break

            @case('promo')
                <details class="sqp-group" data-sqp-group="promo" @if ($query->onSale || $query->flashOnly || $query->featuredOnly || ($kind === ListingKind::Offers && $query->minDiscount)) open @endif>
                    <summary><span>{{ __st('souqify_pages.listing.promo') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span></summary>
                    <div class="sqp-group-body">
                        @foreach ([['sale', 'on_sale', $query->onSale], ['flash', 'flash_sale', $query->flashOnly], ['featured', 'featured', $query->featuredOnly]] as [$param, $text, $checked])
                            <label class="sqp-check"><input type="checkbox" name="{{ $param }}" value="1" @checked($checked)><span class="sqp-check-name">{{ __st('souqify_pages.listing.'.$text) }}</span><span class="sqp-count">{{ $facets['promo'][$param] }}</span></label>
                        @endforeach
                        @if ($kind === ListingKind::Offers)
                            @foreach ([10, 20, 30, 50] as $value)
                                <label class="sqp-check"><input type="radio" name="discount" value="{{ $value }}" @checked($query->minDiscount === $value)><span class="sqp-check-name">{{ __st('catalog.filters.discount_min', ['percent' => $value]) }}</span></label>
                            @endforeach
                        @endif
                    </div>
                </details>
                @break

            @case('availability')
                @if ($kind === ListingKind::NewIn)
                    <details class="sqp-group" data-sqp-group="added" @if ($query->addedWithinDays) open @endif>
                        <summary><span>{{ __st('catalog.filters.added') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span></summary>
                        <div class="sqp-group-body">
                            @foreach (['' => 'catalog.filters.any', '7' => 'catalog.filters.added_7', '30' => 'catalog.filters.added_30'] as $value => $label)
                                <label class="sqp-check"><input type="radio" name="added" value="{{ $value }}" @checked((string) $query->addedWithinDays === (string) $value)><span class="sqp-check-name">{{ __st($label) }}</span></label>
                            @endforeach
                        </div>
                    </details>
                @endif
                <details class="sqp-group" data-sqp-group="availability" @if ($query->inStockOnly || $query->outOfStockOnly) open @endif>
                    <summary><span>{{ __st('catalog.filters.availability') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span></summary>
                    <div class="sqp-group-body">
                        <label class="sqp-check"><input type="checkbox" name="in_stock" value="1" data-sqp-exclusive="availability" @checked($query->inStockOnly)><span class="sqp-check-name">{{ __st('catalog.filters.in_stock') }}</span><span class="sqp-count">{{ $facets['in_stock'] }}</span></label>
                        <label class="sqp-check"><input type="checkbox" name="out_of_stock" value="1" data-sqp-exclusive="availability" @checked($query->outOfStockOnly)><span class="sqp-check-name">{{ __st('catalog.card.out_of_stock') }}</span><span class="sqp-count">{{ $facets['out_of_stock'] }}</span></label>
                    </div>
                </details>
                @break
        @endswitch
    @endforeach

    @if ($sheet)
        <div class="sqp-sheet-foot">
            <button type="submit" class="sq-btn sq-btn-primary h-12 text-base"><span data-sqp-count data-template="{{ __st('souqify_pages.listing.show_results', ['count' => '__n__']) }}" aria-live="polite">{{ __st('souqify_pages.listing.show_results', ['count' => $result->total]) }}</span></button>
            <a href="{{ $resetUrl }}" class="sq-btn sq-btn-outline h-12 px-8 text-base" data-filter-reset>{{ __st('souqify_pages.listing.reset') }}</a>
        </div>
    @else
        <noscript><button type="submit" class="sq-btn sq-btn-primary mt-2 w-full">{{ __st('souqify_pages.listing.apply') }}</button></noscript>
        @if ($query->activeFilters())
            <a href="{{ $resetUrl }}" class="inline-flex w-fit items-center gap-1 text-sm text-sq-primary hover:underline" data-filter-reset data-sqp-nav><x-ui::icon name="x" :size="14" />{{ __st('souqify_pages.listing.clear_all') }}</a>
        @endif
    @endif
</form>
