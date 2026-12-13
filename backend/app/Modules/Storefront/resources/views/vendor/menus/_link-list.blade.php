{{--
    Sortable link list of one menu (header, a footer column, the bottom bar). Footer column
    lists share one Sortable group, so a link can be dragged onto another column. An empty
    list stays a dashed drop zone with a hint ($empty).
    $links, $placement (header|footer|legal), $column (id|null), $targets, $canManage, $empty.
--}}
<div class="relative">
    <ul class="peer grid min-h-2 content-start gap-2 empty:min-h-16 empty:rounded-control empty:border empty:border-dashed empty:border-line" role="list" data-link-list data-placement="{{ $placement }}" @if ($column) data-column="{{ $column }}" @endif @if ($canManage) data-sort-url="{{ vendor_route('store.menus.links.sort') }}" @endif>@foreach ($links as $link)@include('storefront::vendor.menus._link-row', ['link' => $link])@endforeach</ul>
    <p class="pointer-events-none absolute inset-0 hidden place-items-center px-3 text-center text-xs text-ink-secondary peer-empty:grid">{{ $empty }}</p>
</div>
