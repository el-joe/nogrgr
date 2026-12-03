<div class="flex min-w-0 items-center gap-3">
    @if ($sale->banner_path)
        <img src="{{ $sale->bannerUrl() }}" alt="{{ $sale->title }}" width="128" height="72" loading="lazy" class="h-[72px] w-[128px] shrink-0 rounded-control border border-line bg-subtle object-contain">
    @endif
    <div class="min-w-0">
        <p class="font-medium text-ink">{{ $sale->title }}</p>
        @if ($sale->banner_path)
            <p class="truncate text-xs text-ink-secondary">{{ __('commerce::flash_sales.banner_named', ['file' => basename($sale->banner_path)]) }}</p>
        @endif
        @if ($reupload = $sale->bannerReuploadNote())
            <p class="mt-1"><span class="inline-flex items-center gap-1 rounded-chip bg-warning-bg px-2 py-0.5 text-xs font-medium text-warning" title="{{ __('ui.banner_image.legacy_hint') }}" data-banner-reupload><x-ui::icon name="alert-triangle" :size="12" />{{ $reupload }}</span></p>
        @endif
    </div>
</div>
