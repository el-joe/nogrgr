{{--
    "Did you find a product and want it in your store?" (Dashboard 12:11267 section 9,
    #151515 r24 1156 × 235): copy + 3 ticks, "Order a product now" → product request form,
    and the request tracker (Order product · In progress · Added successfully) with the
    store's real counts (ProductRequestsSummaryData) beside the boxes art (12:11962).
    Hidden without the product requests permission. Data: $productRequests.
--}}
@if ($productRequests !== null)
    <section class="vnd-promo grid items-center gap-6 rounded-[24px] p-4 sm:p-6 lg:grid-cols-[minmax(0,1fr)_auto]" aria-labelledby="order-product-title" data-reveal="fade-up" data-dashboard-widget="requests">
        <div class="grid min-w-0 gap-4">
            <div class="grid gap-2">
                <h2 id="order-product-title" class="text-2xl font-bold leading-[1.4] sm:text-[32px]">{{ __('platform::dashboard_home.order.title') }}</h2>
                <p class="text-sm leading-[1.6] text-[#e5e5e5]">{{ __('platform::dashboard_home.order.body') }}</p>
            </div>
            <ul class="flex flex-wrap gap-x-12 gap-y-2 text-xs">
                @foreach (['follow', 'cost', 'source'] as $tick)
                    <li class="flex items-center gap-1.5"><x-ui::icon name="check-circle" :size="16" class="text-success" />{{ __('platform::dashboard_home.order.ticks.'.$tick) }}</li>
                @endforeach
            </ul>
            <div class="flex flex-wrap items-center gap-4">
                @if ($productRequests->createUrl)
                    <a href="{{ $productRequests->createUrl }}" class="vnd-cta vnd-cta-primary w-full rounded-[12px] sm:w-[306px]"><x-ui::icon name="plus" :size="24" />{{ __('platform::dashboard_home.order.cta') }}</a>
                @endif
                @if ($productRequests->total > 0)
                    <a href="{{ $productRequests->listUrl }}" class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">{{ __('platform::dashboard_home.order.list') }}<x-ui::icon name="chevron-right" :size="18" data-flip /></a>
                @endif
            </div>
        </div>
        <div class="flex items-center justify-center gap-4">
            <ol class="vnd-track" data-request-track>
                <li data-done>{{ __('platform::dashboard_home.order.track.ordered') }}</li>
                <li @if ($productRequests->inProgress > 0) data-done @endif>{{ trans_choice('platform::dashboard_home.order.track.progress', $productRequests->inProgress, ['count' => $productRequests->inProgress]) }}</li>
                <li @if ($productRequests->added > 0) data-done @endif>{{ trans_choice('platform::dashboard_home.order.track.added', $productRequests->added, ['count' => $productRequests->added]) }}</li>
            </ol>
            <span class="vnd-order-art shrink-0 max-sm:size-[120px]" aria-hidden="true"></span>
        </div>
    </section>
@endif
