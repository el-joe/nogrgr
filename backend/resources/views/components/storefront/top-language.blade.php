{{--
    Language button of the phone / tablet top bars (storefront shell spec, section 4): globe
    icon that opens the existing preferences sheet (x-sf::preferences, rendered by every
    family header) — the store's own languages (StoreLanguages) plus currency / country.
    look: topbtn (round bordered title-bar button) | head (theme bar button, --sf-hbtn-*).
--}}
@props(['look' => 'topbtn'])
@php($context = app(\App\Modules\Storefront\Services\StorefrontContext::class))
@if (Route::has('storefront.preferences'))
    <button type="button" data-sheet-open="sf-preferences" aria-haspopup="dialog" {{ $attributes->class(['sf-langbtn mo-press', 'sf-topbtn' => $look === 'topbtn', 'sf-hbtn' => $look === 'head']) }} aria-label="{{ __st('shell.preferences.open', ['language' => strtoupper(app()->getLocale()), 'currency' => $context->currencyCode()]) }}">
        <x-ui::icon name="globe" :size="20" />
    </button>
@endif
