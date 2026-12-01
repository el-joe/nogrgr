{{--
    Vendor list-page KPI row (Figma "KPI Card" 271 × 145, Orders 12:15199 / Customers 12:15552):
    white r12, label 14 #787878, value Bold 32, note 12 #A3A3A3, Lottie still on the end
    (resources/images/vendor/analytics, named on the img by data-art), a brand icon (`icon`) or the pulsing "active" dot. Four columns from xl,
    two from sm, a drag / swipe row on phones.

    <x-vendor::stat-cards :label="__('…')" :items="[
        ['key' => 'orders', 'label' => '…', 'value' => '109', 'note' => '…', 'art' => 'kpi-orders.gif', 'size' => 72],
        ['key' => 'active', 'label' => '…', 'value' => '84', 'note' => '…', 'pulse' => true],
    ]" />
--}}
@props(['items' => [], 'label' => null])
<section {{ $attributes->class(['vnd-stat-row -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-2 sm:gap-6 sm:overflow-visible sm:px-0 sm:pb-0 xl:grid-cols-4']) }} @if ($label) aria-label="{{ $label }}" @endif data-drag-scroll>
    @foreach ($items as $item)
        <article class="vnd-stat flex min-h-[145px] w-[271px] shrink-0 snap-start items-center gap-2 rounded-[12px] bg-surface px-3 py-2 sm:w-auto" data-kpi="{{ $item['key'] }}" data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 60 }}">
            <div class="grid min-w-0 flex-1 content-between gap-3 self-stretch py-0 leading-[1.5]">
                <p class="text-sm text-[var(--vnd-text-sub)]">{{ $item['label'] }}</p>
                <p class="truncate text-[28px] font-bold text-[var(--vnd-title)] sm:text-[32px]"><bdi dir="ltr" data-kpi-value>{{ $item['value'] }}</bdi></p>
                <p class="text-xs text-[var(--vnd-text-faint)]">{{ $item['note'] }}</p>
            </div>
            @if ($item['pulse'] ?? false)
                <span class="vnd-analytics-pulse grid size-12 shrink-0 place-items-center" aria-hidden="true"><span></span></span>
            @elseif (! empty($item['icon']))
                <span class="grid size-12 shrink-0 place-items-center text-primary" aria-hidden="true"><x-ui::icon :name="$item['icon']" :size="36" /></span>
            @elseif (! empty($item['art']))
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/images/vendor/analytics/'.$item['art']) }}" alt="" data-art="{{ pathinfo($item['art'], PATHINFO_FILENAME) }}" width="{{ $item['size'] ?? 48 }}" height="{{ $item['size'] ?? 48 }}" class="shrink-0 object-contain" loading="lazy" decoding="async">
            @endif
        </article>
    @endforeach
</section>
