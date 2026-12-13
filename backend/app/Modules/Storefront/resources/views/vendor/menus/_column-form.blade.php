{{-- Footer column create / rename (Store design › Menus), loaded into #menus-modal: title per language. --}}
<form
    id="menus-form"
    method="POST"
    action="{{ $column->exists ? vendor_route('store.menus.columns.update', ['column' => $column->id]) : vendor_route('store.menus.columns.store') }}"
    data-ajax
    novalidate
    class="grid gap-5"
    data-modal-title="{{ $title }}"
    data-submit-label="{{ __('content::store_menus.save') }}"
>
    @csrf
    @if ($column->exists)
        @method('PUT')
    @endif
    <x-ui::locale-tabs id="menus-column-i18n" :locales="$locales">
        @foreach ($locales as $code => $language)
            <x-ui::locale-pane parent="menus-column-i18n" :locale="$code" :active="array_key_first($locales)">
                <x-ui::input :name="'title['.$code.']'" :label="__('content::store_menus.columns.title_field')" :value="$column->exists ? $column->getTranslation('title', $code, false) : null" :required="in_array($code, \App\Modules\Catalog\Support\CatalogLocales::REQUIRED, true)" maxlength="40" :dir="$language['dir'] ?? 'ltr'" />
            </x-ui::locale-pane>
        @endforeach
    </x-ui::locale-tabs>
</form>
