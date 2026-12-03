{{--
    Header buttons of a product page opening the product AI tools (decision #187): "Fetch AI
    price data" and "Generate social media posts" open the SAME remote modals as the product
    card ⋯ menu (#product-price-modal / #product-social-modal, ai::vendor.product-actions.*,
    decision #218), and "Create your ad" (AI Advertising Studio, own permission
    marketing.ads.manage). A tool whose provider cannot run now stays visible but disabled,
    with the reason as tooltip and as a line under the buttons — a click never fails.
    Saved results can always be reopened, so the price / social buttons stay enabled while
    the product has saved data. Data (view composer): $product, $aiTools (null = no manage
    permission). $style: 'button' (x-ui::button, imported product page) or 'cta' (vnd-cta,
    own-product form).
--}}
@php
    $aiTools ??= null;
    $style ??= 'button';
    $aiReasons = [];
@endphp
@if ($aiTools !== null)
    @php
        $actionPrefix = $product->isOwn() ? 'catalog.own-products.actions.' : 'catalog.products.actions.';
    @endphp
    @foreach (['price' => ['icon' => 'tag', 'label' => __('ai::tools.price_finder.open'), 'modal' => 'product-price-modal'], 'social' => ['icon' => 'sparkles', 'label' => __('ai::tools.social.open'), 'modal' => 'product-social-modal']] as $tool => $button)
        @php
            $reason = $aiTools[$tool]['unavailable'];
            $locked = $reason !== null && ! ($aiTools[$tool]['has_saved'] ?? false);
            if ($reason !== null) { $aiReasons[$reason] = true; }
        @endphp
        @if ($style === 'cta')
            <button type="button" class="vnd-cta vnd-cta-outline flex-1 sm:flex-none sm:px-5" @if ($locked) disabled aria-disabled="true" title="{{ $reason }}" data-ai-unavailable @else data-remote-modal="{{ $button['modal'] }}" data-url="{{ vendor_route($actionPrefix.$tool, ['product' => $product->id]) }}" @endif data-ai-tool-open="{{ $tool }}"><x-ui::icon :name="$button['icon']" :size="20" />{{ $button['label'] }}</button>
        @elseif ($locked)
            <x-ui::button variant="secondary" size="lg" :icon="$button['icon']" class="flex-1 sm:flex-none" disabled :title="$reason" data-ai-unavailable :data-ai-tool-open="$tool">{{ $button['label'] }}</x-ui::button>
        @else
            <x-ui::button variant="secondary" size="lg" :icon="$button['icon']" class="flex-1 sm:flex-none" :data-remote-modal="$button['modal']" :data-url="vendor_route($actionPrefix.$tool, ['product' => $product->id])" :data-ai-tool-open="$tool">{{ $button['label'] }}</x-ui::button>
        @endif
    @endforeach
@endif
@php
    // The ad button prints no reason of its own here: all reasons are listed once below.
    $adReason = auth('vendor')->user()?->can('marketing.ads.manage') ? \App\Modules\Ai\Support\AiActions::reason(...\App\Modules\Ai\Support\AiActions::videoAd()) : null;
    if ($adReason !== null) { $aiReasons[$adReason] = true; }
@endphp
@include('ai::vendor.ad-studio.open-button', ['product' => $product ?? null, 'style' => $style, 'label' => __('ai::ad_studio.create_for_product'), 'showReason' => false])
@foreach (array_keys($aiReasons) as $reason)
    @include('ai::partials.unavailable', ['reason' => $reason, 'class' => 'basis-full'])
@endforeach
