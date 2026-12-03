{{--
    Store banner create / edit (VEN-035a, Figma Vendor Panel 85:110108), loaded into
    #vendor-banner-modal: language tabs (title, subtitle, button text), main + mobile
    desktop + phone image (standard size per placement, decision #214), link, schedule, countries (the store's selling countries), placement, active.
--}}
<form
    id="vendor-banner-form"
    method="POST"
    action="{{ $banner->exists ? vendor_route('store.banners.update', ['banner' => $banner->id]) : vendor_route('store.banners.store') }}"
    enctype="multipart/form-data"
    data-ajax
    novalidate
    class="grid gap-5"
    data-modal-title="{{ $title }}"
    data-submit-label="{{ __('engagement::banners.save') }}"
>
    @csrf
    @if ($banner->exists)
        @method('PUT')
    @endif
    <x-ui::locale-tabs id="vendor-banner-i18n" :locales="$locales">
        @foreach ($locales as $code => $language)
            <x-ui::locale-pane parent="vendor-banner-i18n" :locale="$code">
                <div class="grid gap-5">
                    <x-ui::input :name="'title['.$code.']'" :label="__('engagement::banners.fields.title')" :value="$banner->exists ? $banner->getTranslation('title', $code, false) : null" :required="in_array($code, \App\Modules\Catalog\Support\CatalogLocales::REQUIRED, true)" maxlength="120" :dir="$language['dir'] ?? 'ltr'" />
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-ui::input :name="'subtitle['.$code.']'" :label="__('engagement::banners.fields.subtitle')" :value="$banner->exists ? $banner->getTranslation('subtitle', $code, false) : null" maxlength="160" :dir="$language['dir'] ?? 'ltr'" />
                        <x-ui::input :name="'cta_label['.$code.']'" :label="__('engagement::banners.fields.cta_label')" :value="$banner->exists ? $banner->getTranslation('cta_label', $code, false) : null" maxlength="40" :dir="$language['dir'] ?? 'ltr'" />
                    </div>
                </div>
            </x-ui::locale-pane>
        @endforeach
    </x-ui::locale-tabs>
    @php
        /* Standard banner sizes (decision #214): one desktop + one phone image per placement, the same in every theme. */
        $slotMap = collect(\App\Modules\Storefront\Enums\BannerPlacement::cases())->mapWithKeys(fn ($case) => [$case->value => $case->size()->value])->all();
        $slot = ($banner->placement ?? \App\Modules\Storefront\Enums\BannerPlacement::HomeHero)->size();
        $desktopLegacy = $banner->exists && ! $banner->desktopIsStandard() ? __('ui.banner_image.reupload', ['width' => $slot->desktop()[0], 'height' => $slot->desktop()[1]]) : null;
        $phoneLegacy = $banner->exists && ! $banner->phoneIsStandard() ? __('ui.banner_image.reupload', ['width' => $slot->phone()[0], 'height' => $slot->phone()[1]]) : null;
    @endphp
    <div class="grid gap-5 md:grid-cols-2">
        <x-ui::banner-image name="image" device="desktop" :kind="$slot->value" slot-from="placement" :slot-map="$slotMap" :url="$banner->exists ? $banner->imageUrl() : null" :size="$banner->exists && $banner->image_width ? [$banner->image_width, $banner->image_height] : null" :legacy="$desktopLegacy" required />
        <x-ui::banner-image name="mobile_image" device="phone" :kind="$slot->value" slot-from="placement" :slot-map="$slotMap" :url="$banner->exists ? $banner->mobileImageUrl() : null" :size="$banner->exists && $banner->mobile_image_width ? [$banner->mobile_image_width, $banner->mobile_image_height] : null" :legacy="$phoneLegacy" required />
    </div>
    <x-ui::input name="link_url" :label="__('engagement::banners.fields.link')" :value="$banner->link_url" maxlength="500" dir="ltr" placeholder="/c/bags" :helper="__('engagement::banners.fields.link_help')" />
    <x-ui::daterange name="dates" :label="__('engagement::banners.fields.dates')" :from="$banner->starts_at?->toDateString()" :to="$banner->ends_at?->toDateString()" :helper="__('engagement::banners.fields.dates_help')" />
    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui::select name="country_ids" multiple :label="__('engagement::banners.fields.countries')" :options="$countries" :selected="$countryIds" :placeholder="__('engagement::banners.countries_all')" :helper="__('engagement::banners.fields.countries_help')" />
        <x-ui::select name="placement" :label="__('engagement::banners.fields.placement')" :options="$placements" :selected="$banner->placement?->value" :search="false" required />
    </div>
    <x-ui::switch name="is_active" :label="__('engagement::banners.fields.active')" :checked="(bool) $banner->is_active" />
</form>
