{{--
    Souqify order tracking, included by show.blade.php (which sets $d, $money, $address, $line,
    $json, $help). Desktop (Figma 1:75976): status title + expected delivery, Cancel order /
    Support, four-step progress + "Tracking History", live carrier card, shipping address and
    package details. Phones (m 1:80856): "Tracking Order" bar, five-step progress, current
    status card, products, delivery address, help and the fixed "Live Tracking" bar. Data and
    actions as the Elora tracking page; there is no courier or map data, so the carrier card
    stands where Figma draws them.
--}}
@php
    $status = $d['status'];
    $delivered = (bool) $d['delivered_at'] || in_array($status, ['delivered', 'completed'], true);
    $cancelled = in_array($status, ['cancelled', 'refunded', 'returned'], true);
    $shipped = $delivered || $status === 'shipped';
    $processing = $shipped || in_array($status, ['paid', 'processing'], true);
    $reached = $delivered ? 4 : ($shipped ? 3 : ($processing ? 2 : 1));
    $state = static fn (int $position, int $at): string => $position < $at || $delivered ? 'done' : ($position === $at ? 'current' : 'pending');
    $milestones = [
        ['icon' => 'step-check', 'label' => __st('souqify_pages.tracking.steps.confirmed')],
        ['icon' => 'step-check', 'label' => __st('souqify_pages.tracking.steps.processing')],
        ['icon' => 'step-truck', 'label' => __st('souqify_pages.tracking.steps.transit')],
        ['icon' => 'step-home', 'label' => __st('souqify_pages.tracking.steps.delivered')],
    ];
    $phoneSteps = [__st('orders.steps.placed'), __st('souqify_pages.tracking.steps.confirmed'), __st('orders.steps.processing'), __st('orders.steps.shipped'), __st('orders.steps.delivered')];
    $phoneReached = $delivered ? 5 : ($shipped ? 4 : ($processing ? 3 : 1));
    $title = $cancelled ? $d['status_label'] : ($delivered ? __st('souqify_pages.tracking.title_delivered') : ($shipped ? __st('souqify_pages.tracking.title_transit') : __st('souqify_pages.tracking.title_preparing')));
    $events = array_values(array_filter($d['tracking'], static fn (array $step): bool => ! ($step['upcoming'] ?? false)));
    $latest = $events[0] ?? null;
    $label = static fn (array $step): string => $step['label'] === '__placed' ? __st('orders.tracking_placed') : $step['label'];
    $note = $shipped ? __st('souqify_pages.tracking.in_transit') : __st('souqify_pages.tracking.preparing');
    $min = $d['shipping']['delivery_min_date'] ? \Illuminate\Support\Carbon::parse($d['shipping']['delivery_min_date']) : null;
    $max = $d['shipping']['delivery_max_date'] ? \Illuminate\Support\Carbon::parse($d['shipping']['delivery_max_date']) : null;
    $contact = $help ?? (Route::has('storefront.pages.show') ? route('storefront.pages.show', ['slug' => 'contact']) : null);
    $units = array_sum(array_map(static fn (array $item): int => (int) $item['quantity'], $d['items']));
    $carrierName = $d['carrier']['name'] ?: ($d['shipping']['company'] ?? '—');
    $detailsUrl = route('storefront.orders.show', $d['uuid']);
    $number = __st('elora_pages.account.order_title', ['number' => $d['number']]);
@endphp
<x-sf::layout :title="__st('souqify_pages.tracking.title')" nav="orders" page="order-tracking" :seo="$seo">
    <div class="sq-wrap sqa sqt" data-sf-account>
        <x-sf::souqify.inner.account.appbar :title="__st('souqify_pages.success.tracking')" :sub="$d['carrier']['tracking'] ?: $d['number']" :back="$detailsUrl">
            <span class="sqt-pill"><span class="sqa-ico sqa-ico-box" aria-hidden="true"></span>{{ $d['status_label'] }}</span>
        </x-sf::souqify.inner.account.appbar>

        <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sqa-crumbs">
            <ol>
                <li><a href="{{ route('storefront.home') }}">{{ __st('shell.home') }}</a><span class="sqa-ico sqa-ico-crumb rtl:-scale-x-100" aria-hidden="true"></span></li>
                <li><a href="{{ route('storefront.orders.index') }}">{{ __st('account.nav.orders') }}</a><span class="sqa-ico sqa-ico-crumb rtl:-scale-x-100" aria-hidden="true"></span></li>
                <li><a href="{{ $detailsUrl }}" aria-current="page">{{ $number }}</a></li>
            </ol>
        </nav>

        <header class="sqt-head" data-reveal="fade-up">
            <div class="grid gap-2">
                <h1>{{ $title }}</h1>
                <p>
                    @if ($delivered && $d['delivered_at'])
                        {{ __st('orders.delivered_on', ['date' => $d['delivered_at']->translatedFormat('l, M j')]) }}
                    @elseif (! $cancelled && $min)
                        {{ __st('souqify_pages.tracking.expected') }}: <span class="text-sf-accent">{{ $min->translatedFormat('l, M j') }}@if ($max && ! $max->isSameDay($min)) – {{ $max->translatedFormat('l, M j') }}@endif</span>
                    @else
                        <span dir="ltr">{{ $d['number'] }}</span>
                    @endif
                </p>
            </div>
            <div class="sqt-actions">
                @if ($d['cancellable'])
                    <button type="button" class="sqa-btn sqt-btn sqt-cancel mo-press" data-sheet-open="sf-cancel-order" data-cancel-order="{{ $json(['url' => route('store-api.v1.orders.cancel', $d['uuid']), 'number' => $d['number'], 'paid' => $d['payment_status'] === 'paid' ? $money($d['totals']['grand_total']) : null]) }}"><span class="sqa-ico sqa-ico-trash" aria-hidden="true"></span>{{ __st('orders.cancel') }}</button>
                @endif
                @if ($contact)
                    <a href="{{ $contact }}" class="sqa-btn sqa-btn-primary sqt-btn mo-press"><span class="sqa-ico sqa-ico-call" aria-hidden="true"></span>{{ __st('souqify_pages.tracking.support') }}</a>
                @endif
            </div>
        </header>

        @unless ($cancelled)
            <ol class="sqt-msteps" aria-label="{{ __st('souqify_pages.tracking.progress') }}" data-reveal="fade">
                @foreach ($phoneSteps as $index => $name)
                    @php($at = $state($index + 1, $phoneReached))
                    <li data-at="{{ $at }}" @if ($at === 'current') aria-current="step" @endif><span class="sqt-mdot" aria-hidden="true">@if ($at !== 'pending')<span class="sqa-ico sqa-ico-check-ring"></span>@endif</span><span>{{ $name }}</span></li>
                @endforeach
            </ol>

            @if ($latest && ! $delivered)
                <section class="sqt-now" data-reveal="fade-up">
                    <div class="flex items-start justify-between gap-3">
                        <div class="grid min-w-0 gap-1">
                            <h2>{{ $label($latest) }}</h2>
                            <p class="text-xs">{{ $note }}</p>
                            @if ($latest['note'])<p class="flex items-center gap-1 text-xs"><span class="sqa-ico sqa-ico-pin sqt-ico-sm" aria-hidden="true"></span>{{ $latest['note'] }}</p>@endif
                        </div>
                        <p class="shrink-0 text-end text-[11px]">{{ $latest['at']?->translatedFormat('M j, Y') }}<br>{{ $latest['at']?->translatedFormat('h:i A') }}</p>
                    </div>
                    <div class="sqt-status">
                        <span class="sqa-ico sqa-ico-track" aria-hidden="true"></span>
                        <div class="grid gap-1">
                            <p class="text-xs font-semibold text-sf-accent">{{ __st('elora_pages.tracking.current') }}</p>
                            <p class="text-[11px] text-[#8f8f8f]">{{ $shipped ? __st('elora_pages.tracking.in_transit') : __st('elora_pages.tracking.preparing') }}</p>
                        </div>
                    </div>
                </section>
            @endif
        @endunless

        <div class="sqa-detail sqt-grid">
            <div class="sqa-col">
                <section class="sqa-card sqt-history sqt-o-history" aria-labelledby="sq-history-title" id="tracking" data-reveal="fade-up">
                    @unless ($cancelled)
                        <ol class="sq-steps" role="list" aria-label="{{ __st('souqify_pages.tracking.progress') }}">
                            @foreach ($milestones as $index => $step)
                                @php($at = $state($index + 1, $reached))
                                <li class="sq-step" data-state="{{ $at }}" @if ($at === 'current') aria-current="step" @endif>
                                    <span class="sq-step-dot" aria-hidden="true"><span class="sqa-ico sqa-ico-{{ $at === 'done' ? 'step-check' : $step['icon'] }}"></span></span>
                                    <span class="sq-step-label">{{ $step['label'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endunless

                    <div class="grid gap-5">
                        <h2 id="sq-history-title" class="text-lg font-semibold text-sf-ink">{{ __st('souqify_pages.tracking.history') }}</h2>
                        <ol class="grid" data-reveal-stagger>
                            @foreach ($events as $event)
                                @php($current = $loop->first && ! $delivered && ! $cancelled)
                                <li class="sq-history" data-state="{{ $current ? 'current' : 'done' }}" data-reveal="fade-up">
                                    <span class="grid content-start text-end">
                                        <span class="text-sm font-medium text-sf-ink">{{ $event['at']?->translatedFormat('h:i A') }}</span>
                                        <span class="text-[11px] uppercase tracking-wide text-[#8f8f8f]">{{ $event['at']?->isToday() ? __st('souqify_pages.tracking.today') : ($event['at']?->isYesterday() ? __st('souqify_pages.tracking.yesterday') : $event['at']?->translatedFormat('M j')) }}</span>
                                    </span>
                                    <span class="sq-history-dot" aria-hidden="true"></span>
                                    <span class="grid gap-1 pb-6">
                                        <span class="text-sm font-semibold text-sf-ink">{{ $label($event) }}</span>
                                        @if (! empty($event['description']))<span class="text-xs text-[#8f8f8f]">{{ $event['description'] }}</span>@elseif ($current)<span class="text-xs text-[#8f8f8f]">{{ $note }}</span>@endif
                                        @if ($event['note'])<span class="text-xs {{ $current ? 'text-sf-accent' : 'text-[#8f8f8f]' }}">{{ $event['note'] }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                        @if (count($events) <= 1)
                            <p class="text-xs text-[#8f8f8f]">{{ __st('orders.tracking_empty') }}</p>
                        @endif
                    </div>
                </section>
            </div>

            <aside class="sqa-col">
                <section class="sqa-card sqt-o-live" data-reveal="fade-up" aria-labelledby="sq-live-title">
                    <div class="sq-live-art" aria-hidden="true"><span class="sqa-ico sqa-ico-pin sqt-ico-lg"></span></div>
                    <h2 id="sq-live-title" class="text-base font-semibold text-sf-ink">{{ __st('souqify_pages.tracking.live') }}</h2>
                    @if ($d['carrier']['url'])
                        <p class="text-xs text-[#8f8f8f]">{{ __st('souqify_pages.tracking.live_body') }}</p>
                        <a href="{{ $d['carrier']['url'] }}" target="_blank" rel="noopener noreferrer" class="sqa-btn sqa-btn-primary mo-press w-full"><span class="sqa-ico sqa-ico-track" aria-hidden="true"></span>{{ __st('souqify_pages.tracking.open_carrier', ['carrier' => $d['carrier']['name'] ?? '']) }}</a>
                    @else
                        <p class="text-xs text-[#8f8f8f]">{{ __st('souqify_pages.tracking.live_pending') }}</p>
                    @endif
                </section>

                <ul class="sqt-products sqt-o-products" role="list" data-reveal="fade-up">
                    @foreach ($d['items'] as $item)
                        <li class="sqa-card sqa-line">
                            <x-sf::souqify.inner.account.thumbs :images="[$item['image_url']]" />
                            <div class="sqa-line-text">
                                <p class="sqa-line-name" dir="auto">{{ $item['name'] }}</p>
                                <p class="sqa-line-price">{{ $money($item['total']) }}</p>
                                <p class="sqa-line-meta">{{ collect([$item['variant'], $number])->filter()->implode(' · ') }}</p>
                            </div>
                            <p class="sqa-line-meta">{{ __st('orders.qty', ['count' => $item['quantity']]) }}</p>
                        </li>
                    @endforeach
                </ul>

                <section class="sqa-card sqt-info sqt-o-address" data-reveal="fade-up">
                    <div class="grid gap-3">
                        <h2>{{ __st('souqify_pages.tracking.address') }}</h2>
                        <p class="flex items-center gap-3 text-sm font-semibold text-sf-ink"><span class="sqa-ico sqa-ico-pin text-sf-accent" aria-hidden="true"></span><span dir="auto">{{ $address['full_name'] ?? '' }}</span></p>
                        <p class="ps-8 text-sm leading-relaxed text-[#8f8f8f]" dir="auto">{{ $line ?: '—' }}</p>
                        @if (! empty($address['phone']))<p class="ps-8 text-sm text-[#8f8f8f]">{{ __st('elora_pages.tracking.phone') }} <span dir="ltr">{{ $address['phone'] }}</span></p>@endif
                    </div>
                    <div class="grid gap-3 border-t border-[#f3f4f6] pt-4">
                        <h2>{{ __st('souqify_pages.tracking.package') }}</h2>
                        <dl class="sqa-rows">
                            <div><dt>{{ __st('souqify_pages.tracking.carrier') }}</dt><dd>{{ $carrierName }}</dd></div>
                            <div><dt>{{ __st('souqify_pages.tracking.number') }}</dt><dd dir="ltr">{{ $d['carrier']['tracking'] ?: '—' }}</dd></div>
                            <div><dt>{{ __st('souqify_pages.tracking.items') }}</dt><dd>{{ __st('orders.qty', ['count' => $units]) }}</dd></div>
                            <div><dt>{{ __st('orders.total') }}</dt><dd>{{ $money($d['totals']['grand_total']) }}</dd></div>
                        </dl>
                    </div>
                    <a href="{{ $detailsUrl }}" class="sqa-pill mo-press">{{ __st('orders.view_details') }}</a>
                </section>

                <section class="sqt-help sqt-o-help" data-reveal="fade-up">
                    <h2>{{ __st('elora_pages.tracking.help') }}</h2>
                    <p>{{ __st('elora_pages.tracking.help_body') }}</p>
                    @if ($contact)<a href="{{ $contact }}" class="sqa-btn sqa-btn-ink mo-press w-full">{{ __st('elora_pages.tracking.contact') }}</a>@endif
                    @if ($d['cancellable'])
                        <button type="button" class="sqa-pill sqa-pill-danger mo-press" data-sheet-open="sf-cancel-order" data-cancel-order="{{ $json(['url' => route('store-api.v1.orders.cancel', $d['uuid']), 'number' => $d['number'], 'paid' => $d['payment_status'] === 'paid' ? $money($d['totals']['grand_total']) : null]) }}"><span class="sqa-ico sqa-ico-trash" aria-hidden="true"></span>{{ __st('orders.cancel') }}</button>
                    @endif
                </section>
            </aside>
        </div>

        @if ($d['carrier']['url'])
            <div class="sf-bar sqt-livebar">
                <a href="{{ $d['carrier']['url'] }}" target="_blank" rel="noopener noreferrer" class="sqa-btn sqa-btn-primary sqa-btn-pill mo-press"><span class="sqt-beacon" aria-hidden="true"></span>{{ __st('elora_pages.tracking.live') }}</a>
            </div>
        @endif
    </div>
    @if ($d['cancellable'])
        <x-sf::order.cancel-modal />
    @endif
</x-sf::layout>
