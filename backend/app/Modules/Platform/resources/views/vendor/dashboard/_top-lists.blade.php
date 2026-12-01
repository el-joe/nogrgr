{{--
    Top customers (lifetime spend) and top products (revenue in the period) under the
    latest orders (B3 plan, BA §3.3). Data: $performance->topCustomers / topProducts (USD).
--}}
@php
    $number = fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
@endphp
<div class="grid gap-4 xl:grid-cols-2 xl:gap-6">
    @foreach (['customers' => $performance->topCustomers, 'products' => $performance->topProducts] as $kind => $rows)
        <section class="grid content-start gap-4 rounded-[12px] bg-surface p-4 sm:p-6" aria-labelledby="top-{{ $kind }}-title" data-top-list="{{ $kind }}">
            <div class="grid gap-1">
                <h3 id="top-{{ $kind }}-title" class="text-xl font-semibold leading-[1.5] text-[var(--vnd-card-title)]">{{ __('platform::dashboard_home.top.'.$kind) }}</h3>
                <p class="text-sm text-[var(--vnd-card-sub)]">{{ __('platform::dashboard_home.top.'.$kind.'_sub') }}</p>
            </div>
            @if ($rows === [])
                <x-ui::empty-state variant="no-data" :icon="$kind === 'customers' ? 'users' : 'box'" :title="__('platform::dashboard_home.top.empty_'.$kind)" :description="__('platform::dashboard_home.top.empty_body')" compact />
            @else
                <ol class="grid gap-2" data-reveal-stagger>
                    @foreach ($rows as $row)
                        <li class="flex items-center gap-3 rounded-[12px] bg-subtle px-3 py-2.5">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-primary-subtle text-sm font-semibold text-primary" dir="ltr">{{ $loop->iteration }}</span>
                            <div class="grid min-w-0 flex-1 gap-0.5">
                                <p class="truncate text-sm font-medium text-ink">{{ $row['name'] }}</p>
                                <p class="truncate text-xs text-ink-muted">
                                    @if ($kind === 'customers')
                                        {{ trans_choice('platform::dashboard_home.top.orders', $row['orders'], ['count' => $number($row['orders'])]) }}
                                    @else
                                        {{ trans_choice('platform::dashboard_home.top.units', $row['units'], ['count' => $number($row['units'])]) }} · {{ __('platform::dashboard_home.top.margin', ['value' => $row['margin_label']]) }}
                                    @endif
                                </p>
                            </div>
                            <bdi dir="ltr" class="shrink-0 text-sm font-semibold text-ink">{{ $kind === 'customers' ? $row['spent'] : $row['revenue'] }}</bdi>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endforeach
</div>
