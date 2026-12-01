{{--
    Product cell (Figma 12:15910 "Product", mobile card head 12:24211): square kind tile
    (object-contain art), subject + reference, the unread-replies dot.
--}}
@php
    $kind = $request->kind();
    $unread = (int) $request->getAttribute('vendor_unread_count');
    $icon = match ($kind) {
        \App\Modules\Catalog\Enums\RequestKind::Manufacturing => 'box',
        \App\Modules\Catalog\Enums\RequestKind::Brand => 'award',
        default => 'tp-request',
    };
@endphp
<a href="{{ vendor_route('requests.'.$kind->value.'.show', ['id' => $request->id]) }}" class="vnd-req-product flex min-w-0 max-w-[340px] items-center gap-2 rounded-control focus-visible:outline-2">
    <span class="vnd-req-thumb grid aspect-square size-10 shrink-0 place-items-center rounded-[8px]" aria-hidden="true"><x-ui::icon :name="$icon" :size="22" /></span>
    <span class="grid min-w-0 gap-0.5">
        <span class="vnd-req-name flex min-w-0 items-center gap-1.5">
            <span class="truncate">{{ $request->subject() }}</span>
            @if ($unread > 0)
                <span class="vnd-req-unread inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[11px] font-semibold" title="{{ trans_choice('catalog::vendor_requests.unread', $unread, ['count' => $unread]) }}">{{ $unread }}<span class="sr-only"> {{ trans_choice('catalog::vendor_requests.unread', $unread, ['count' => $unread]) }}</span></span>
            @endif
        </span>
        <bdi dir="ltr" class="vnd-req-ref truncate text-xs">{{ $request->reference() }}</bdi>
    </span>
</a>
