{{--
    Round search button of a phone title bar (storefront shell spec, section 3): always the
    last action, after the page's own actions. Opens the store search page, where the search
    field is the first thing on the screen.
--}}
@if (Route::has('storefront.search'))
    <a href="{{ route('storefront.search') }}" {{ $attributes->class(['sf-topbtn mo-press']) }} aria-label="{{ __st('shell.open_search') }}"><x-ui::icon name="search" :size="20" /></a>
@endif
