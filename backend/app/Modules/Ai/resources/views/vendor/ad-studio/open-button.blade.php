{{--
    Opens the "Create your Ad" Ad Studio modal (decision #219) for a product (product pages)
    or with the product picker. $style: 'button' (x-ui::button) | 'cta' (vnd-cta). Hidden
    without marketing.ads.manage. When the ad providers are missing the modal still opens on
    its "disabled with reason" state (design 345:12963) — banner + Upgrade plan.
    Data (view composer): $adStudio, $product?.
--}}
@php($adStudio ??= null)
@php($style ??= 'button')
@if ($adStudio !== null && ($adStudio['canCreate'] || $adStudio['unavailable'] !== null))
    @php($card = $adStudio['product'] ?? (($product ?? null) instanceof \App\Modules\Catalog\Models\StoreProduct ? ['id' => $product->id, 'name' => '', 'image' => null] : null))
    @if ($style === 'cta')
        <button type="button" class="vnd-cta vnd-cta-outline flex-1 sm:flex-none sm:px-5" data-ad-studio-open @if ($card) data-product-id="{{ $card['id'] }}" @endif><x-ui::icon name="ad-video" :size="20" />{{ $label ?? __('ai::ad_studio.create') }}</button>
    @else
        <x-ui::button variant="secondary" size="lg" icon="ad-video" class="flex-1 sm:flex-none" data-ad-studio-open :data-product-id="$card['id'] ?? null">{{ $label ?? __('ai::ad_studio.create') }}</x-ui::button>
    @endif
@endif
