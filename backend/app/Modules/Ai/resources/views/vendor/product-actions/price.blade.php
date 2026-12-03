{{--
    "Fetch AI price data" modal body (approved design 342:11128 — results 342:11330, empty
    342:11555, running 342:11682, partial error 342:11897, disabled 342:11977, apply confirm
    342:12049, history 342:12134; decision #218). Countries to search (store selling
    countries, "All selling countries"), "Include product image in search", provider + runs
    left, Fetch prices (one queued job per country, parallel) → per-country progress →
    market KPIs (low / median / high / your customer price) + Suggested price card →
    "Apply to price list" confirm (old → new customer price and profit per country, written
    through the price list service, #206) and the listings table per country tab. Behaviour:
    product-actions/price.js. Data: $product, $header, $tool (ProductActionsPresenter::price).
--}}
@php
    $quota = $tool['quota'];
    $reason = $tool['unavailable'] ?? (($quota['reached'] ?? false) ? __('ai::tools.quota.reached_price', ['max' => (int) $quota['max'], 'left' => 0, 'date' => \Illuminate\Support\Carbon::parse($quota['resets_at'])->translatedFormat('j M Y')]) : null);
    $locked = $reason !== null;
    $countries = $tool['countries'];
@endphp
<div class="pa-root" data-pa-price
    data-modal-title="{{ __('ai::actions.price.title') }}"
    data-modal-subtitle="{{ "\u{2068}".\Illuminate\Support\Str::limit($header['name'], 80)."\u{2069}" }} · {{ __('ai::actions.price.subtitle') }}"
    data-overview-url="{{ $tool['urls']['overview'] }}"
    data-fetch-url="{{ $tool['urls']['fetch'] }}"
    data-plan-url="{{ $tool['urls']['plan'] }}"
    data-apply-url="{{ $tool['urls']['apply'] }}"
    data-cancel-url="{{ $tool['urls']['cancel'] }}"
    data-poll-ms="3000"
    @if ($locked) data-locked @endif>
    @include('ai::vendor.product-actions._tabs', ['first' => __('ai::actions.price.tab'), 'count' => $tool['history_count']])

    <div class="grid gap-5" data-pa-panel="main">
        @if ($locked)
            <div class="pa-banner" data-tone="warning" role="note">
                <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <p class="pa-banner-title">{{ __('ai::actions.price.disabled_title') }}</p>
                    <p class="pa-banner-text" data-ai-unavailable-reason>{{ $reason }}</p>
                </div>
                @if (Route::has('vendor.finance.subscription') && auth('vendor')->user()?->can('finance.subscription.view') && ($quota['reached'] ?? false))
                    <a class="pa-outline-btn pa-outline-btn-sm shrink-0" href="{{ vendor_route('finance.subscription') }}">{{ __('ai::actions.see_plans') }}</a>
                @endif
            </div>
        @endif

        <div class="pa-banner" data-tone="danger" hidden role="alert" data-price-partial>
            <x-ui::icon name="alert-triangle" :size="20" class="pa-banner-icon" />
            <div class="grid min-w-0 flex-1 gap-0.5">
                <p class="pa-banner-title" data-partial-title data-template="{{ __('ai::actions.price.partial_title', ['countries' => '__COUNTRIES__']) }}"></p>
                <p class="pa-banner-text" data-partial-text></p>
            </div>
            @unless ($locked)
                <div class="flex flex-wrap gap-2" data-partial-retry data-template="{{ __('ai::actions.price.retry_country', ['country' => '__COUNTRY__']) }}"></div>
            @endunless
        </div>

        <div class="grid gap-5" data-price-view="main">
            @include('ai::vendor.product-actions._product')

            <form class="pa-panel-box" data-price-form novalidate>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="pa-label me-2">{{ __('ai::actions.price.countries') }}</span>
                    @foreach ($countries as $id => $name)
                        <label class="pa-chip-toggle">
                            <input type="checkbox" name="country_ids[]" value="{{ $id }}" class="sr-only" @checked($loop->index < 3) @disabled($locked) data-price-country>
                            <span>{{ $name }}</span><x-ui::icon name="check" :size="16" class="pa-chip-check" />
                        </label>
                    @endforeach
                    @if (count($countries) > 1)
                        <button type="button" class="pa-chip-toggle" aria-pressed="false" @disabled($locked) data-price-all>{{ __('ai::actions.price.all_countries', ['count' => count($countries)]) }}</button>
                    @endif
                </div>
                <p class="pa-error" hidden role="alert" data-country-error>{{ __('ai::actions.price.pick_country') }}</p>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                        <x-ui::switch name="include_image" :label="__('ai::actions.price.include_image')" :checked="true" :disabled="$locked" />
                        <span class="pa-muted" data-quota-line>{{ collect([__('ai::actions.price.web_search'), $tool['provider'], $quota['label'] ?? null])->filter()->implode(' · ') }}</span>
                    </div>
                    <button type="submit" class="pa-primary-btn" @disabled($locked) @if ($locked) title="{{ $reason }}" @endif data-price-fetch>
                        <x-ui::icon name="search" :size="20" /><span>{{ __('ai::actions.price.fetch') }}</span>
                    </button>
                </div>
            </form>

            <div class="grid gap-3" data-price-state="loading"><x-ui::skeleton class="h-28" /><x-ui::skeleton class="h-40" /></div>

            <div class="pa-state-card" hidden data-price-state="{{ $locked ? 'locked' : 'empty' }}">
                <span class="pa-state-icon"><x-ui::icon :name="$locked ? 'lock' : 'tag'" :size="24" /></span>
                <p class="pa-state-title">{{ $locked ? __('ai::actions.price.locked_title') : __('ai::actions.price.empty_title') }}</p>
                <p class="pa-state-text">{{ $locked ? __('ai::actions.price.locked_text') : __('ai::actions.price.empty_text') }}</p>
            </div>

            <div class="pa-running" hidden data-price-state="running">
                <div class="flex items-center justify-between gap-3">
                    <p class="pa-running-title" data-running-title data-template="{{ __('ai::actions.price.running_title', ['count' => '__COUNT__']) }}"></p>
                    <span class="pa-running-percent" dir="ltr" data-running-percent></span>
                </div>
                <progress class="pa-progress" max="100" value="5" data-running-bar></progress>
                <ul class="grid gap-3" data-running-rows></ul>
                <div class="pa-banner" data-tone="info">
                    <x-ui::icon name="info" :size="20" class="pa-banner-icon" />
                    <div class="grid gap-0.5">
                        <p class="pa-banner-title">{{ __('ai::actions.close_hint_title') }}</p>
                        <p class="pa-banner-text">{{ __('ai::actions.price.close_hint') }}</p>
                    </div>
                </div>
            </div>

            <div class="grid gap-5" hidden data-price-state="results">
                <div class="pa-kpis">
                    <div class="pa-kpi"><span class="pa-kpi-label">{{ __('ai::actions.price.market_low') }}</span><strong class="pa-kpi-value" dir="ltr" data-kpi="min"></strong><span class="pa-kpi-hint" data-kpi="min_source"></span></div>
                    <div class="pa-kpi"><span class="pa-kpi-label">{{ __('ai::actions.price.median') }}</span><strong class="pa-kpi-value" dir="ltr" data-kpi="median"></strong><span class="pa-kpi-hint" data-kpi="offers" data-template="{{ __('ai::actions.price.offers', ['offers' => '__OFFERS__', 'countries' => '__COUNTRIES__']) }}"></span></div>
                    <div class="pa-kpi"><span class="pa-kpi-label">{{ __('ai::actions.price.market_high') }}</span><strong class="pa-kpi-value" dir="ltr" data-kpi="max"></strong><span class="pa-kpi-hint" data-kpi="max_source"></span></div>
                    <div class="pa-kpi"><span class="pa-kpi-label">{{ __('ai::actions.price.your_price') }}</span><strong class="pa-kpi-value" dir="ltr" data-kpi="own"></strong><span class="pa-kpi-hint" data-kpi="own_vs" data-below="{{ __('ai::actions.price.below_median', ['percent' => '__P__']) }}" data-above="{{ __('ai::actions.price.above_median', ['percent' => '__P__']) }}" data-equal="{{ __('ai::actions.price.at_median') }}"></span></div>
                    <div class="pa-suggest" data-suggest-card>
                        <span class="pa-suggest-label"><x-ui::icon name="sparkles" :size="18" />{{ __('ai::actions.price.suggested') }}</span>
                        <strong class="pa-suggest-value" dir="ltr" data-kpi="suggested"></strong>
                        <p class="pa-suggest-text" data-kpi="suggested_text" data-template="{{ __('ai::actions.price.suggested_text', ['count' => '__COUNT__']) }}"></p>
                        <div class="flex flex-wrap gap-2">
                            @if ($tool['can_apply'])
                                <button type="button" class="pa-primary-btn pa-primary-btn-sm" data-price-apply-open><x-ui::icon name="check" :size="20" />{{ __('ai::actions.price.apply') }}</button>
                                <button type="button" class="pa-outline-btn pa-outline-btn-sm" data-price-adjust data-url="{{ vendor_route('catalog.products.price-list', ['product' => $product->id]) }}">{{ __('ai::actions.price.adjust') }}</button>
                            @else
                                <button type="button" class="pa-primary-btn pa-primary-btn-sm" disabled title="{{ __('ai::actions.price.apply_own') }}"><x-ui::icon name="check" :size="20" />{{ __('ai::actions.price.apply') }}</button>
                                <a class="pa-outline-btn pa-outline-btn-sm" href="{{ vendor_route('catalog.own-products.edit', ['product' => $product->id]) }}">{{ __('ai::actions.price.adjust') }}</a>
                            @endif
                        </div>
                        @unless ($tool['can_apply'])
                            <p class="pa-muted">{{ __('ai::actions.price.apply_own') }}</p>
                        @endunless
                    </div>
                </div>

                <div class="pa-tabs pa-tabs-sm" role="tablist" data-country-tabs></div>
                <div class="pa-table-wrap">
                    <table class="pa-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('ai::actions.price.col_store') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_title') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_original') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_usd') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_match') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_found') }}</th>
                                <th scope="col">{{ __('ai::actions.price.col_link') }}</th>
                            </tr>
                        </thead>
                        <tbody data-listings></tbody>
                    </table>
                    <div class="p-6" hidden data-listings-empty>
                        <x-ui::empty-state icon="search" compact :title="__('ai::tools.price_finder.empty_title')" :description="__('ai::tools.price_finder.empty')" />
                    </div>
                </div>
                <p class="pa-muted">{{ __('ai::actions.price.table_note') }}</p>
            </div>
        </div>

        {{-- Apply to price list — confirm step (342:12049) --}}
        <div class="grid gap-5" hidden data-price-view="confirm">
            @include('ai::vendor.product-actions._product')
            <div class="pa-banner" data-tone="info">
                <x-ui::icon name="info" :size="20" class="pa-banner-icon" />
                <div class="grid gap-0.5">
                    <p class="pa-banner-title" data-confirm-title data-template="{{ __('ai::actions.price.confirm_title', ['price' => '__PRICE__']) }}"></p>
                    <p class="pa-banner-text">{{ __('ai::actions.price.confirm_text') }}</p>
                </div>
            </div>
            <div class="pa-table-wrap">
                <table class="pa-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('ai::actions.price.col_country') }}</th>
                            <th scope="col">{{ __('ai::actions.price.col_now') }}</th>
                            <th scope="col">{{ __('ai::actions.price.col_after') }}</th>
                            <th scope="col">{{ __('ai::actions.price.col_profit') }}</th>
                        </tr>
                    </thead>
                    <tbody data-confirm-rows></tbody>
                </table>
            </div>
        </div>
    </div>

    @include('ai::vendor.product-actions._history', ['kind' => 'price', 'url' => $tool['urls']['history'], 'days' => $tool['history_days']])

    <span hidden data-price-texts
        data-exact="{{ __('ai::actions.price.exact') }}"
        data-similar="{{ __('ai::actions.price.similar') }}"
        data-open="{{ __('ai::actions.price.open') }}"
        data-done="{{ __('ai::actions.status.done') }}"
        data-failed="{{ __('ai::actions.status.failed') }}"
        data-running="{{ __('ai::actions.status.running') }}"
        data-queued="{{ __('ai::actions.status.queued') }}"
        data-last="{{ __('ai::actions.price.last_fetched', ['date' => '__DATE__']) }}"
        data-kept="{{ $tool['history_days'] !== null ? __('ai::actions.price.kept', ['days' => $tool['history_days']]) : '' }}"
        data-apply-count="{{ __('ai::actions.price.apply_count', ['count' => '__COUNT__']) }}"
        data-generic="{{ __('ai::tools.errors.generic') }}"></span>

    <template data-modal-note><span data-price-note>{{ $tool['history_days'] !== null ? __('ai::actions.price.kept', ['days' => $tool['history_days']]) : '' }}</span></template>
    <template data-modal-footer>
        <x-ui::button hidden data-overlay-close data-run-background>{{ __('ai::actions.run_background') }}</x-ui::button>
        <x-ui::button variant="secondary" hidden data-run-cancel data-confirm-text="{{ __('ai::actions.cancel_confirm') }}">{{ __('ai::actions.cancel_job') }}</x-ui::button>
        <x-ui::button icon="check" hidden data-confirm-apply>{{ __('ai::actions.price.apply') }}</x-ui::button>
        <x-ui::button variant="secondary" hidden data-confirm-back>{{ __('ai::actions.back') }}</x-ui::button>
        <x-ui::button variant="secondary" data-overlay-close data-run-close>{{ __('ai::actions.close') }}</x-ui::button>
    </template>
</div>
