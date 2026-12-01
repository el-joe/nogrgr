{{--
    Opportunity card (Today's chances 12:12050 card / Dashboard 12:11267 "Selected winning
    opportunities"), built on x-ui::product-card (square media, object-contain): "Already
    added" pill (top-end), "Cheaper than market by" pill (bottom-start, red / glass when
    added), tag chips (category · trend · competition), "The best markets" flags, the four
    stat rings (Opp. score · Est. profit · Competition · Product status), Your cost /
    Below market boxes, the dark "Recommended markup" box, then the `actions` slot.
    :insight = OpportunityInsightData (Catalog), money already USD-formatted by the DTO.

    <x-ui::opportunity-card :image="$url" :name="$name" :summary="$summary" :insight="$insight">
        <x-slot:actions>…</x-slot:actions>
    </x-ui::opportunity-card>
--}}
@props(['image' => null, 'name', 'summary' => null, 'insight', 'added' => null])
@php
    /** @var \App\Modules\Catalog\DTOs\Vendor\OpportunityInsightData $insight */
    $added ??= $insight->isAdded();
    $percent = fn (float $value): string => rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    $below = $insight->belowMarket;
    $cost = $insight->yourCost;
    $markup = $cost->minor > 0 ? (int) round(($insight->suggestedPrice->minor - $cost->minor) / $cost->minor * 100) : 0;
    $competitionFill = match ($insight->competition->value) { 'low' => 22, 'medium' => 55, default => 88 };
    $heatFill = match ($insight->heat->value) { 'hot' => 85, 'warm' => 55, default => 25 };
    $profitFill = (int) max(6, min(100, $insight->estimatedProfitPercent * 2));
    $rings = [
        ['label' => __('catalog::vendor.opportunities.insight.score'), 'value' => (string) $insight->score, 'fill' => max(4, min(100, $insight->score)), 'tone' => 'score'],
        ['label' => __('catalog::vendor.opportunities.insight.est_profit'), 'value' => '+'.$percent($insight->estimatedProfitPercent).'%', 'fill' => $profitFill, 'tone' => 'profit'],
        ['label' => __('catalog::vendor.opportunities.insight.competition'), 'value' => __('catalog::opportunity_card.competition_short.'.$insight->competition->value), 'fill' => $competitionFill, 'tone' => 'competition-'.$insight->competition->value],
        ['label' => __('catalog::vendor.opportunities.insight.status'), 'value' => $insight->heat->label(), 'fill' => $heatFill, 'tone' => 'heat', 'hot' => $insight->heat->value === 'hot'],
    ];
@endphp
<x-ui::product-card {{ $attributes->class(['ui-opp-card']) }} :image="$image" :name="$name" :summary="$summary" data-opportunity="{{ $insight->productId }}">
    <x-slot:media>
        <span class="ui-product-chip ui-opp-added absolute end-4 top-4" @if (! $added) hidden @endif data-added-ribbon>{{ __('catalog::opportunity_card.already') }}</span>
        @if ($below !== null)
            <span @class(['ui-opp-cheaper absolute bottom-4 start-4', 'is-glass' => $added]) data-cheaper>
                <span class="block text-xs">{{ __('catalog::opportunity_card.cheaper_by') }}</span>
                <strong class="block text-base font-semibold" dir="ltr">{{ $below['low'] }}% - {{ $below['high'] }}%</strong>
            </span>
        @endif
    </x-slot:media>
    <x-slot:meta>
        <div class="-order-1 flex flex-wrap gap-2" data-opp-tags>
            @if ($insight->category)
                <span class="ui-opp-tag" data-tone="info">{{ $insight->category }}</span>
            @endif
            <span class="ui-opp-tag" data-tone="{{ $insight->trend->tone() }}"><span class="ui-opp-dot" aria-hidden="true"></span>{{ $insight->trend->label() }}</span>
            <span class="ui-opp-tag" data-tone="{{ $insight->competition->tone() }}"><span class="ui-opp-dot" aria-hidden="true"></span>{{ $insight->competition->label() }}</span>
        </div>

        <div class="grid gap-2">
            <p class="text-base font-medium text-[var(--vnd-title,var(--color-ink))]">{{ __('catalog::vendor.opportunities.insight.best_markets') }}</p>
            @if ($insight->markets === [])
                <p class="text-xs text-[var(--vnd-text-sub,var(--color-ink-muted))]">{{ __('catalog::opportunity_card.no_markets') }}</p>
            @else
                <ul class="ui-opp-markets" aria-label="{{ __('catalog::vendor.opportunities.insight.best_markets') }}">
                    @foreach ($insight->markets as $market)
                        <li title="{{ $market['name'] }}"><span aria-hidden="true">{{ $market['flag'] }}</span><span dir="ltr">{{ $market['iso2'] }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <dl class="ui-opp-rings">
            @foreach ($rings as $ring)
                <div class="grid justify-items-center gap-1.5">
                    <dt class="text-center text-xs text-[var(--vnd-title,var(--color-ink))]">{{ $ring['label'] }}</dt>
                    <dd class="ui-opp-ring" data-tone="{{ $ring['tone'] }}" style="--opp-fill: {{ $ring['fill'] }}">
                        <svg viewBox="0 0 48 48" width="48" height="48" aria-hidden="true">
                            <circle cx="24" cy="24" r="21" pathLength="100" class="ui-opp-ring-track" />
                            <circle cx="24" cy="24" r="21" pathLength="100" class="ui-opp-ring-arc" />
                        </svg>
                        <span class="ui-opp-ring-value" dir="ltr">{{ $ring['value'] }}@if ($ring['hot'] ?? false)<span aria-hidden="true"> 🔥</span>@endif</span>
                    </dd>
                </div>
            @endforeach
        </dl>

        <div class="grid grid-cols-2 gap-2">
            <div class="ui-product-price-light">
                <span class="flex items-center gap-1.5 text-xs uppercase">{{ __('catalog::vendor.opportunities.insight.your_cost') }}<x-ui::icon name="info" :size="18" class="shrink-0" title="{{ __('catalog::opportunity_card.cost_info') }}" /></span>
                <strong class="text-2xl font-bold" dir="ltr">{{ $cost->format() }}</strong>
                <span class="text-xs">{{ __('catalog::opportunity_card.product_delivery') }}</span>
            </div>
            <div class="ui-product-price-light">
                <span class="text-xs uppercase">{{ __('catalog::vendor.opportunities.insight.below_market') }}</span>
                <strong class="text-2xl font-bold" dir="ltr">{{ $below !== null ? $below['low'].'% - '.$below['high'].'%' : '—' }}</strong>
                <span class="text-xs">{{ __('catalog::opportunity_card.compared') }}</span>
            </div>
        </div>

        <div class="ui-product-price-dark ui-opp-markup">
            <span class="text-xs uppercase">{{ __('catalog::opportunity_card.markup') }}</span>
            <strong class="text-2xl font-bold text-primary" dir="ltr">+{{ $markup }}%</strong>
            <span class="text-xs">{{ __('catalog::opportunity_card.suggested', ['price' => $insight->suggestedPrice->format()]) }}</span>
        </div>
    </x-slot:meta>
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
</x-ui::product-card>
