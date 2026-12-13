{{--
    Storefront footer per family (Ecommet 1:573, Elora rebuilt in Elora style, Souqify 1:81429).
    Shows the tenant's own name / logo. Link columns (title + links) and the bottom-bar links
    come from Store design › Menus (StorefrontShell::footerLinks(), seeded with the theme's
    own footer); a column disappears when it has no live links. Copyright line / about text / social icons from Appearance › Footer (no store-written
    line = the family footer's own default line).
--}}
@props(['family'])
@php
    $links = app(\App\Modules\Storefront\Services\Catalog\StorefrontShell::class)->footerLinks();
    $columns = $links['columns'];
    $name = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $copyright = app(\App\Modules\Storefront\Services\Appearance\StorefrontAppearance::class)->copyright();
@endphp
<x-dynamic-component :component="'sf::footer.'.$family" :columns="$columns" :legal="$links['legal']" :name="$name" :copyright="$copyright" />
