{{--
    New central product card (VEN-011) — client "New in products" grid 12:13819 (decision #101)
    on x-ui::product-card (square, contain): purple "New" chip, name, summary, the dark price
    box (central price, before markup and shipping) and the light stock box, then the preview
    square + the purple full-width "Add to store" (client "Create your Ad" slot). With
    $adFlow (dashboard "New in products", Figma 12:11267) the CTA is "Add to store & create
    your Ad": import, then the AI Advertising Studio opens on the new store product.
    Review page (decision #181): with $tab = Pending the card adds the "Reject" square and
    the CTA reads "Approve"; with $tab = Rejected the chip says "Rejected" and the CTA is
    "Restore" (back to Pending). Without $tab (dashboard rail) the card is unchanged.
--}}
@php
    $staff = auth('vendor')->user();
    $canManage = (bool) $staff?->can('catalog.products.manage');
    // Decision #218: the "Add to store & create your Ad" CTA is always shown in the ad flow, disabled with the reason when ads are unavailable.
    $withAd = (bool) ($adFlow ?? false);
    $adReason = $withAd ? ($staff?->can('marketing.ads.manage') ? \App\Modules\Ai\Support\AiActions::reason(...\App\Modules\Ai\Support\AiActions::videoAd()) : __('ai::actions.menu.no_ads_permission')) : null;
    $image = $product->media->first()?->url();
    $tab = $tab ?? null;
    $isRejected = $tab === \App\Modules\Catalog\Enums\NewProductTab::Rejected;
    $isPending = $tab === \App\Modules\Catalog\Enums\NewProductTab::Pending;
@endphp
<x-ui::product-card
    :image="$image"
    :name="$product->name"
    :summary="$product->summary"
    :badge="__('catalog::vendor.new.'.($isRejected ? 'rejected_badge' : 'badge'))"
    :badge-tone="$isRejected ? 'danger' : 'purple'"
    :price-label="__('catalog::vendor.new.cost')"
    :price="$product->costBasis()->format()"
    :price-hint="__('catalog::vendor.new.cost_hint')"
    :side-label="__('catalog::vendor.new.stock')"
    :side-value="number_format((int) $product->stock)"
    :side-hint="__('catalog::vendor.new.stock_hint')"
>
    <x-slot:actions>
        {{-- Review card: three actions; on a narrow card the CTA drops to its own row. --}}
        <div @class(['flex gap-2', 'flex-wrap' => $isPending])>
            <x-ui::button variant="secondary" size="xl" icon="eye" class="ui-btn-square w-14 shrink-0" data-remote-modal="new-preview-modal" :data-url="vendor_route('catalog.products.new.show', ['central' => $product->id])" :data-preview-id="$product->id" :aria-label="__('catalog::vendor.new.preview_named', ['name' => $product->name])" :title="__('catalog::vendor.new.preview')"><span class="sr-only">{{ __('catalog::vendor.new.preview') }}</span></x-ui::button>
            @if ($canManage && $isRejected)
                <x-ui::button size="xl" icon="refresh" class="vnd-card-cta-ad flex-1" data-review-one :data-url="vendor_route('catalog.products.new.restore')" :data-id="$product->id">{{ __('catalog::vendor.new.restore') }}</x-ui::button>
            @elseif ($canManage)
                @if ($isPending)
                    <x-ui::button variant="secondary" size="xl" icon="x" class="ui-btn-square w-14 shrink-0" data-review-one :data-url="vendor_route('catalog.products.new.reject')" :data-id="$product->id" :aria-label="__('catalog::vendor.new.reject_named', ['name' => $product->name])" :title="__('catalog::vendor.new.reject')"><span class="sr-only">{{ __('catalog::vendor.new.reject') }}</span></x-ui::button>
                @endif
                @if ($withAd && $adReason)
                    <x-ui::button size="xl" icon="ad-magic" class="vnd-card-cta-ad flex-1" disabled :title="$adReason" data-ai-unavailable>{{ __('catalog::opportunity_card.add_and_ad') }}</x-ui::button>
                @elseif ($withAd)
                    <x-ui::button size="xl" icon="ad-magic" class="vnd-card-cta-ad flex-1" data-import-one data-then-ad :data-url="vendor_route('catalog.products.new.import')" :data-id="$product->id" :data-product-name="$product->name" :data-product-image="$image"><span data-label>{{ __('catalog::opportunity_card.add_and_ad') }}</span></x-ui::button>
                @else
                    <x-ui::button size="xl" :icon="$isPending ? 'check' : 'plus'" :class="'vnd-card-cta-ad flex-1'.($isPending ? ' min-w-32' : '')" data-import-one :data-url="vendor_route('catalog.products.new.import')" :data-id="$product->id">{{ __('catalog::vendor.new.'.($isPending ? 'approve' : 'add')) }}</x-ui::button>
                @endif
            @endif
        </div>
        @if ($withAd && $adReason && $canManage && ! $isRejected)
            @include('ai::partials.unavailable', ['reason' => $adReason])
        @endif
    </x-slot:actions>
</x-ui::product-card>
