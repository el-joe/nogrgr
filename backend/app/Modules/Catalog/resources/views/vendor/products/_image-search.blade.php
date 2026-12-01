{{--
    Search by photo (VEN-010 filters, StoreProductImageSearchService): the camera button
    picks a photo, it is POSTed to $url and the list reloads with the ranked image_ids[]
    (hidden multi select bound to the $target filters). While active, a pill shows the
    match count with a clear button. Errors: 422 bad photo, 429 quota, 503 unavailable
    (toasts). Behaviour: panels/vendor/catalog.js [data-image-search].
--}}
<div class="flex flex-wrap items-center gap-2" data-image-search data-url="{{ $url }}" data-target="{{ $target }}">
    <label class="ui-btn ui-btn-secondary ui-btn-md h-10 cursor-pointer gap-2 px-4 text-sm leading-5" data-image-search-trigger>
        <x-ui::icon name="camera" :size="18" />
        <span>{{ __('catalog::vendor.products.image_search.button') }}</span>
        <x-ui::spinner :size="16" class="hidden" data-image-search-spinner />
        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-image-search-input>
    </label>
    <select name="image_ids[]" multiple hidden aria-hidden="true" tabindex="-1" data-filter data-image-search-ids></select>
    <span class="hidden items-center gap-1 rounded-full bg-primary-subtle py-1 ps-3 pe-1 text-sm font-medium text-ink-brand" data-image-search-active>
        <span data-image-search-label></span>
        <button type="button" class="grid size-6 place-items-center rounded-full hover:bg-primary/10" data-image-search-clear aria-label="{{ __('catalog::vendor.products.image_search.clear') }}"><x-ui::icon name="x" :size="14" /></button>
    </span>
</div>
