{{--
    Vendor › Notifications (VEN-090, Figma 12:17282 / mobile 12:24611): "Notifications" +
    "n unread" pill + subtitle, "Mark all as read", filter chips (All · Unread · each
    category, with counts), then the white r24 list card. Rows come from the Yajra inbox
    endpoint page by page (infinite scroll: skeleton rows while loading, error + retry,
    empty state) and new ones prepend live (Reverb via the bell). Each row opens its target
    (marks read); unread rows carry "Mark as read". On phones the title sits in the black
    header. Data: $unread, $counts {all, unread, read, categories}, $categories.
--}}
@php
    $number = fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
    $chips = [
        ['key' => 'all', 'label' => __('notifications::panel.inbox.all'), 'count' => $counts['all'], 'category' => '', 'state' => ''],
        ['key' => 'unread', 'label' => \App\Modules\Notifications\Enums\ReadState::Unread->label(), 'count' => $counts['unread'], 'category' => '', 'state' => 'unread'],
    ];
    foreach ($categories as $category) {
        $chips[] = ['key' => $category->value, 'label' => $category->label(), 'count' => $counts['categories'][$category->value] ?? 0, 'category' => $category->value, 'state' => ''];
    }
@endphp
<x-vendor::layout :title="__('notifications::panel.title')" :heading="__('notifications::panel.title')" :subheading="__('notifications::panel.vendor_subtitle')" page="vendor-notifications">
    <div class="grid gap-6" data-inbox
        data-url="{{ vendor_route('notifications.data') }}"
        data-counts-url="{{ vendor_route('notifications.counts') }}"
        data-unread-one="{{ trans_choice('notifications::panel.unread_count', 1, ['count' => ':count']) }}"
        data-unread-many="{{ trans_choice('notifications::panel.unread_count', 5, ['count' => ':count']) }}">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div class="grid min-w-0 gap-1 max-lg:hidden">
                <div class="flex flex-wrap items-center gap-4">
                    <h1 class="text-[32px] font-bold leading-[1.5] text-ink">{{ __('notifications::panel.title') }}</h1>
                    <span class="inline-flex h-9 items-center rounded-full bg-[#fde4dd] px-4 text-xs text-primary dark:bg-primary/15" data-unread-pill @if ($unread === 0) hidden @endif>{{ trans_choice('notifications::panel.unread_count', $unread, ['count' => $number($unread)]) }}</span>
                </div>
                <p class="text-sm text-ink-muted">{{ __('notifications::panel.vendor_subtitle') }}</p>
            </div>
            <form method="POST" action="{{ vendor_route('notifications.read-all') }}" data-ajax novalidate data-notification-mark-all-page class="w-full lg:w-auto" @if ($unread === 0) hidden @endif>
                @csrf
                <button type="submit" class="vnd-cta vnd-cta-primary w-full rounded-[8px] lg:w-[212px]">{{ __('notifications::panel.inbox.mark_all_vendor') }}</button>
            </form>
        </header>

        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('notifications::panel.inbox.filter_label') }}">
            @foreach ($chips as $chip)
                <button type="button" class="vnd-chip-filter shrink-0" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-inbox-chip="{{ $chip['key'] }}" data-category="{{ $chip['category'] }}" data-state="{{ $chip['state'] }}">
                    {{ $chip['label'] }}<span class="vnd-chip-count" dir="ltr" data-chip-count>{{ $number($chip['count']) }}</span>
                </button>
            @endforeach
        </div>

        <section class="vnd-inbox" aria-labelledby="inbox-title" aria-busy="true" data-inbox-card>
            <h2 id="inbox-title" class="sr-only">{{ __('notifications::panel.title') }}</h2>
            <div class="grid gap-3" data-inbox-list role="feed" aria-busy="true"></div>

            <div class="grid gap-3" data-inbox-loading aria-hidden="true">
                @for ($i = 0; $i < 4; $i++)
                    <div class="flex items-center justify-between gap-4 rounded-[12px] px-6 py-4">
                        <div class="grid flex-1 gap-2">
                            <x-ui::skeleton class="h-5 w-64 max-w-full" />
                            <x-ui::skeleton class="h-4 w-96 max-w-full" />
                            <x-ui::skeleton class="h-3 w-24" />
                        </div>
                        <x-ui::skeleton class="h-9 w-32 max-lg:hidden" />
                    </div>
                @endfor
            </div>

            <div data-inbox-empty hidden>
                <x-ui::empty-state icon="bell" :title="__('notifications::panel.inbox.empty_title')" :description="__('notifications::panel.inbox.vendor_empty_description')" compact />
            </div>

            <div data-inbox-error hidden>
                <x-ui::empty-state variant="error" :title="__('notifications::panel.inbox.load_error')" compact>
                    <button type="button" class="vnd-cta vnd-cta-outline rounded-[12px] px-5" data-inbox-retry><x-ui::icon name="refresh" :size="20" />{{ __('notifications::panel.inbox.retry') }}</button>
                </x-ui::empty-state>
            </div>

            <div class="h-px" data-inbox-sentinel aria-hidden="true"></div>
            <p class="pt-4 text-center text-xs text-ink-muted" data-inbox-end hidden>{{ __('notifications::panel.inbox.end') }}</p>
        </section>
    </div>
</x-vendor::layout>
