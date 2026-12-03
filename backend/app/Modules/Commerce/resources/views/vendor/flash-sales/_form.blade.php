{{--
    Store flash sale create / edit / view (VEN-041a, Figma Tenant Panel 87:111915), loaded
    into #vendor-flash-sale-modal (or #vendor-flash-sale-view-modal read-only): title per
    language, discount %, dates, countries (the store's selling countries), store product
    picker (remote search over imported + own products), banner upload, active.
--}}
@php
    $banner = $sale->bannerUrl();
    $countryIds = $sale->exists ? $sale->countryRows->pluck('country_id')->map(fn ($id) => (int) $id)->all() : [];
@endphp
<form
    id="{{ $editable ? 'vendor-flash-sale-form' : 'vendor-flash-sale-view' }}"
    method="POST"
    action="{{ $sale->exists ? vendor_route('marketing.flash-sales.update', ['flashSale' => $sale->id]) : vendor_route('marketing.flash-sales.store') }}"
    enctype="multipart/form-data"
    @if ($editable) data-ajax data-share-check-url="{{ vendor_route('marketing.flash-sales.share-check') }}" @endif
    novalidate
    class="grid gap-5"
    data-modal-title="{{ $title }}"
    data-submit-label="{{ __('commerce::promotions.save') }}"
>
    @csrf
    @if ($sale->exists)
        @method('PUT')
    @endif
    <fieldset @disabled(! $editable) class="grid gap-5">
        <div class="grid gap-5 sm:grid-cols-2">
            @foreach ($locales as $code => $language)
                <x-ui::input :name="'title['.$code.']'" :label="__('commerce::flash_sales.fields.title_locale', ['locale' => strtoupper($code)])" :value="$sale->exists ? $sale->getTranslation('title', $code, false) : null" :required="in_array($code, \App\Modules\Catalog\Support\CatalogLocales::REQUIRED, true)" maxlength="120" :dir="$language['dir'] ?? 'ltr'" />
            @endforeach
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui::input name="discount_percentage" :label="__('commerce::flash_sales.fields.discount')" :value="$sale->discount_percentage !== null ? rtrim(rtrim(number_format((float) $sale->discount_percentage, 2, '.', ''), '0'), '.') : null" inputmode="decimal" dir="ltr" placeholder="20%" :helper="__('commerce::flash_sales.fields.discount_help')" required />
            <x-ui::select name="country_ids" multiple :label="__('commerce::flash_sales.fields.countries')" :options="$countries" :selected="$countryIds" :placeholder="__('commerce::promotions.all_countries')" :helper="__('commerce::promotions.countries_help')" />
        </div>
        <x-ui::daterange name="dates" :label="__('commerce::flash_sales.fields.dates')" :from="$sale->starts_at?->toDateString()" :to="$sale->ends_at?->toDateString()" required />
        <x-ui::select name="products" multiple :label="__('commerce::flash_sales.fields.products')" :options="$products" :selected="array_keys($products)" :ajax-url="$editable ? vendor_route('marketing.flash-sales.products.search') : null" :placeholder="__('commerce::vendor_promotions.flash_sales.search_products')" :helper="__('commerce::vendor_promotions.flash_sales.products_help')" required />
        @if ($editable)
            {{-- Advice only (never blocks saving): products the typed percent would sell at a loss for the store. Filled by catalog.js from share-check. --}}
            <div class="grid gap-1.5 rounded-control bg-warning-bg px-3 py-2.5 text-[13px] text-warning" role="status" aria-live="polite" data-share-warning @if ($shareWarnings === []) hidden @endif>
                <p class="flex items-start gap-2 font-medium">
                    <x-ui::icon name="alert-triangle" :size="16" class="mt-0.5 shrink-0" />
                    <span data-share-warning-title data-one="{{ __('commerce::vendor_promotions.flash_sales.share_warning.title_one') }}" data-many="{{ __('commerce::vendor_promotions.flash_sales.share_warning.title_many') }}">{{ $shareWarnings === [] ? '' : (count($shareWarnings) === 1 ? __('commerce::vendor_promotions.flash_sales.share_warning.title_one') : __('commerce::vendor_promotions.flash_sales.share_warning.title_many', ['count' => count($shareWarnings)])) }}</span>
                </p>
                <ul class="grid gap-1 ps-6" data-share-warning-list>
                    @foreach ($shareWarnings as $warning)
                        <li>{{ $warning->text() }}</li>
                    @endforeach
                </ul>
                <p class="ps-6">{{ __('commerce::vendor_promotions.flash_sales.share_warning.hint') }}</p>
            </div>
        @endif
        {{-- Optional banner: desktop + phone image of the standard flash sale size (decision #214). --}}
        <div class="grid gap-2">
            <p class="text-sm font-medium text-ink">{{ __('commerce::flash_sales.fields.banner') }}</p>
            <div class="grid gap-5 md:grid-cols-2">
                <x-ui::banner-image name="banner" device="desktop" kind="flash_sale" :url="$banner" :size="$sale->banner_width ? [$sale->banner_width, $sale->banner_height] : null" :legacy="$banner ? $sale->bannerReuploadNote() : null" />
                <x-ui::banner-image name="mobile_banner" device="phone" kind="flash_sale" :url="$sale->mobileBannerUrl()" :size="$sale->mobile_banner_width ? [$sale->mobile_banner_width, $sale->mobile_banner_height] : null" />
            </div>
        </div>
        <x-ui::switch name="is_active" :label="__('commerce::flash_sales.fields.active')" :checked="(bool) $sale->is_active" />
    </fieldset>
</form>
