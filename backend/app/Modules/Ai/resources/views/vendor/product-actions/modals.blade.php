{{--
    Containers of the product action modals (approved design 335:10147, decision #218),
    rendered once per page that offers the actions (products grid, product edit page, own
    product form). Each is a large panel modal (#207) whose body, header tabs, footer note
    and footer buttons come from one remote fragment (panels/remote-modal.js slots):
    ai::vendor.product-actions.social | price | translate | share. Openers:
    <button data-remote-modal="product-social-modal" data-url="{{ vendor_route('catalog.products.actions.social', …) }}">.
    Behaviour: panels/vendor/product-actions/*.js.
--}}
@foreach ([
    'social' => [__('ai::actions.social.title'), __('ai::actions.load_error')],
    'price' => [__('ai::actions.price.title'), __('ai::actions.load_error')],
    'translate' => [__('ai::actions.translate.title'), __('ai::actions.load_error')],
    'share' => [__('ai::actions.share.title'), __('ai::actions.load_error')],
] as $action => [$title, $error])
    <x-ui::modal :id="'product-'.$action.'-modal'" :title="$title" subtitle=" " class="pa-modal" data-product-action="{{ $action }}">
        <x-slot:filters><div class="contents" data-remote-filters></div></x-slot:filters>
        @include('catalog::admin.partials.remote-states', ['error' => $error])
        <x-slot:note><span class="contents" data-remote-note></span></x-slot:note>
        <x-slot:footer>
            <div class="pa-footer-actions" data-remote-footer>
                <x-ui::button variant="secondary" data-overlay-close>{{ __('ai::actions.close') }}</x-ui::button>
            </div>
        </x-slot:footer>
    </x-ui::modal>
@endforeach
