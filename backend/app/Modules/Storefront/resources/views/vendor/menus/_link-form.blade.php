{{--
    Menu link create / edit (Store design › Menus), loaded into #menus-modal: where it shows
    (footer column / bottom bar; header links stay in the header), what it opens (store page,
    category, product, built-in page or custom URL — only the chosen kind's field shows,
    panels/vendor/menus.js), label per language (optional when the destination has a name),
    visible. $link, $columns (id => title), $targets (StoreMenuService::targetOptions()).
--}}
@php
    use App\Modules\Storefront\Enums\MenuLinkPlacement;
    use App\Modules\Storefront\Enums\MenuLinkTarget;

    $placement = $link->placement;
    $type = $link->target_type ?? MenuLinkTarget::Page;
    $ref = (string) $link->target_ref;
    $refFor = fn (MenuLinkTarget $kind): ?string => $type === $kind ? $ref : null;
@endphp
<form
    id="menus-form"
    method="POST"
    action="{{ $link->exists ? vendor_route('store.menus.links.update', ['link' => $link->id]) : vendor_route('store.menus.links.store') }}"
    data-ajax
    novalidate
    class="grid gap-5"
    data-modal-title="{{ $title }}"
    data-submit-label="{{ __('content::store_menus.save') }}"
    data-menu-link-form
>
    @csrf
    @if ($link->exists)
        @method('PUT')
    @endif

    @if ($placement === MenuLinkPlacement::Header)
        <input type="hidden" name="placement" value="header">
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui::select name="placement" :label="__('content::store_menus.links.placement')" :options="[MenuLinkPlacement::Footer->value => __('content::store_menus.links.column'), MenuLinkPlacement::Legal->value => __('content::store_menus.legal.title')]" :selected="$placement->value" :search="false" data-menu-placement />
            <div data-when-placement="footer" @if ($placement !== MenuLinkPlacement::Footer) hidden @endif>
                <x-ui::select name="column_id" :label="__('content::store_menus.links.column')" :options="$columns" :selected="$link->column_id" :search="false" required />
            </div>
        </div>
    @endif

    <x-ui::radio-group name="target_type" :label="__('content::store_menus.links.target_type')" :options="MenuLinkTarget::options()" :value="$type->value" required data-menu-target-type />

    <div class="grid gap-1.5">
        <div data-target-field="page" @if ($type !== MenuLinkTarget::Page) hidden @endif>
            <x-ui::select name="target_ref[page]" :label="__('content::store_menus.links.target')" :options="$targets['pages']" :selected="$refFor(MenuLinkTarget::Page)" :placeholder="__('content::store_menus.links.pick_page')" required />
        </div>
        <div data-target-field="category" @if ($type !== MenuLinkTarget::Category) hidden @endif>
            @if ($targets['categories'] === [])
                <p class="rounded-control bg-subtle px-3 py-2.5 text-sm text-ink-secondary">{{ __('content::store_menus.links.no_categories') }}</p>
            @else
                <x-ui::select name="target_ref[category]" :label="__('content::store_menus.links.target')" :options="$targets['categories']" :selected="$refFor(MenuLinkTarget::Category)" :placeholder="__('content::store_menus.links.pick_category')" required />
            @endif
        </div>
        <div data-target-field="product" @if ($type !== MenuLinkTarget::Product) hidden @endif>
            <x-ui::select name="target_ref[product]" :label="__('content::store_menus.links.target')" :ajax-url="vendor_route('store.menus.products')" :options="$type === MenuLinkTarget::Product && $ref !== '' ? [$ref => trim((string) $link->label) ?: '#'.$ref] : []" :selected="$refFor(MenuLinkTarget::Product)" :placeholder="__('content::store_menus.links.pick_product')" required />
        </div>
        <div data-target-field="builtin" @if ($type !== MenuLinkTarget::Builtin) hidden @endif>
            <x-ui::select name="target_ref[builtin]" :label="__('content::store_menus.links.target')" :options="$targets['builtins']" :selected="$refFor(MenuLinkTarget::Builtin)" :placeholder="__('content::store_menus.links.pick_builtin')" required />
        </div>
        <div data-target-field="custom" @if ($type !== MenuLinkTarget::Custom) hidden @endif>
            <x-ui::input name="url" :label="__('content::store_menus.links.url')" :value="$link->url" maxlength="500" dir="ltr" placeholder="/offers" :helper="__('content::store_menus.links.url_help')" required />
        </div>
        <p class="ui-error text-xs text-danger" role="alert" data-error-for="target" hidden></p>
    </div>

    <div class="grid gap-2">
        <x-ui::locale-tabs id="menus-link-i18n" :locales="$locales">
            @foreach ($locales as $code => $language)
                <x-ui::locale-pane parent="menus-link-i18n" :locale="$code" :active="array_key_first($locales)">
                    <x-ui::input :name="'label['.$code.']'" :label="__('content::store_menus.links.label')" :value="$link->exists ? $link->getTranslation('label', $code, false) : null" maxlength="60" :dir="$language['dir'] ?? 'ltr'" />
                </x-ui::locale-pane>
            @endforeach
        </x-ui::locale-tabs>
        <p class="text-xs text-ink-secondary" data-label-optional-help @unless ($type->labelOptional()) hidden @endunless>{{ __('content::store_menus.links.label_optional_help') }}</p>
    </div>

    <x-ui::switch name="is_active" :label="__('content::store_menus.links.active')" :checked="(bool) $link->is_active" />
</form>
