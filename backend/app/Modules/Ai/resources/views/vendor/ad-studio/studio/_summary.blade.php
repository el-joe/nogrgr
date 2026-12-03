{{-- "Your ad" summary (sticky side, steps 1–5): choices so far, cost + credits left + ETA, mini preview in the chosen frame. --}}
<aside class="ads-summary" aria-labelledby="ads-summary-title" data-ads-summary>
    <h3 id="ads-summary-title" class="ads-summary-title">{{ __('ai::ad_studio.studio.summary.title') }}</h3>
    <dl class="ads-summary-rows">
        @foreach (['format', 'language', 'script', 'voice', 'images', 'music'] as $row)
            <div class="ads-summary-row"><dt>{{ __('ai::ad_studio.studio.summary.'.$row) }}</dt><dd data-ads-summary-value="{{ $row }}">—</dd></div>
        @endforeach
    </dl>
    <p class="ads-cost"><x-ui::icon name="zap" :size="16" class="ads-cost-icon" /><span data-ads-cost></span></p>
    <div class="ads-mini ads-aspect-9x16" data-ads-mini role="img" aria-label="{{ __('ai::ad_studio.studio.summary.preview') }}">
        <span class="ads-product-tile">
            @if ($product['image'] ?? null)
                <img src="{{ $product['image'] }}" alt="" class="size-full object-contain" data-ads-mini-image data-ads-product-image>
            @else
                <img src="" alt="" class="size-full object-contain" hidden data-ads-mini-image data-ads-product-image>
            @endif
        </span>
    </div>
</aside>
