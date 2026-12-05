{{-- End of an infinite-scroll grid: shown once every page is loaded (catalog/listing.js toggles [data-load-end]). --}}
@props(['visible' => false])
<p {{ $attributes->class(['py-6 text-center text-sm font-medium text-sf-muted']) }} data-load-end role="status" @unless ($visible) hidden @endunless>{{ __st('catalog.end_of_list') }}</p>
