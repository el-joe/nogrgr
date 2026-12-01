{{-- Store change: type tile + "Add Kuwait, Bahrain · Remove Toys". --}}
@php
    $separator = app()->getLocale() === 'ar' ? '، ' : ', ';
@endphp
<div class="vnd-req-product flex min-w-0 max-w-[420px] items-center gap-2">
    <span class="vnd-req-thumb grid aspect-square size-10 shrink-0 place-items-center rounded-[8px]" aria-hidden="true"><x-ui::icon :name="$request->type === \App\Modules\Catalog\Enums\TenantChangeType::Countries ? 'globe' : 'grid'" :size="22" /></span>
    <span class="grid min-w-0 gap-0.5">
        <span class="vnd-req-name truncate">{{ $request->type->label() }}</span>
        <span class="vnd-req-ref line-clamp-2 text-xs">
            @if ($added !== [])
                {{ __('catalog::requests.tenant_changes.add_line', ['items' => implode($separator, $added)]) }}
            @endif
            @if ($added !== [] && $removed !== [])
                ·
            @endif
            @if ($removed !== [])
                {{ \Illuminate\Support\Str::ucfirst(__('catalog::requests.tenant_changes.remove_line', ['items' => implode($separator, $removed)])) }}
            @endif
            @if ($added === [] && $removed === [])
                —
            @endif
        </span>
    </span>
</div>
