{{-- Appearance › Header links / Footer: header and footer links live in Store design › Menus ($kind = header | footer). --}}
<x-ui::card :title="__('content::store_menus.appearance.'.$kind.'_title')" :subtitle="__('content::store_menus.appearance.help')">
    @if (auth('vendor')->user()?->can('store.menus.view'))
        <x-ui::button size="sm" variant="secondary" icon="link" :href="vendor_route('store.menus.index', ['tab' => $kind])">{{ __('content::store_menus.appearance.open') }}</x-ui::button>
    @endif
</x-ui::card>
