{{--
    Vendor dashboard "Partner Program" card (VEN-009b, Figma 12:11267 section 10, #151515
    r24 1156 × 397): badge, title + pitch, the store's referral link with Copy, "Invite a
    merchant" (native share, copy fallback), then the stats — Link visits (30 days +
    change), Registered traders (+ active in 30 days) and Available reward with Withdraw
    (partner program page). Rendered only for staff with partner.view; data from the
    Affiliates view composer ($partner).
--}}
@if (! empty($partner))
    @php
        $number = fn (int $value): string => \Illuminate\Support\Number::format($value, locale: \App\Shared\Support\Locale::numberLocale());
        $delta = $partner['visits_delta'] ?? null;
    @endphp
    <section class="vnd-promo grid gap-6 rounded-[24px] p-4 sm:p-6 lg:grid-cols-[minmax(0,541px)_minmax(0,448px)] lg:justify-between" aria-labelledby="partner-widget-title" data-reveal="fade-up" data-partner-widget>
        <div class="grid min-w-0 content-center gap-4">
            <span class="inline-flex items-center gap-2 justify-self-start rounded-full bg-[#2a1a0e] px-4 py-2.5 text-sm text-primary"><x-ui::icon name="gift" :size="22" />{{ __('platform::dashboard_home.partner.badge') }}</span>
            <h2 id="partner-widget-title" class="text-2xl font-bold leading-[1.5] sm:text-[32px]">{{ __('platform::dashboard_home.partner.title') }}</h2>
            <p class="text-sm leading-[1.6] text-[#c1c1c1]">{{ __('platform::dashboard_home.partner.body', ['commission' => $partner['commission']]) }}</p>
            <div class="flex items-center gap-2 rounded-[12px] bg-[#f5f5f5] p-2.5 ps-4">
                <x-ui::icon name="link" :size="22" class="shrink-0 text-[#5e5e5e]" />
                <span class="min-w-0 flex-1 truncate text-base text-[#5e5e5e]" dir="ltr">{{ $partner['link'] }}</span>
                <button type="button" class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-[8px] bg-primary px-6 text-base font-medium text-white hover:bg-[#e66504]" data-copy-text="{{ $partner['link'] }}"><x-ui::icon name="copy" :size="20" />{{ __('affiliates::panel.referral.copy') }}</button>
            </div>
            <button type="button" class="vnd-cta vnd-cta-outline w-full rounded-[8px]" data-partner-share data-link="{{ $partner['link'] }}" data-title="{{ __('platform::dashboard_home.partner.share_title') }}"><x-ui::icon name="users" :size="20" />{{ __('platform::dashboard_home.partner.invite') }}</button>
        </div>
        <div class="grid grid-cols-2 gap-6">
            <div class="grid gap-3 rounded-[12px] bg-[#232323] p-3">
                <span class="flex items-center gap-2 text-sm text-[#c1c1c1]"><span class="grid size-8 place-items-center rounded-[8px] bg-[#2d1f47] text-[#a78bfa]"><x-ui::icon name="eye" :size="18" /></span>{{ __('platform::dashboard_home.partner.visits') }}</span>
                <strong class="text-2xl font-semibold sm:text-[32px]" dir="ltr">{{ $number($partner['visits'] ?? 0) }}</strong>
                @if ($delta !== null)
                    <span class="justify-self-start rounded-full bg-[#dcfce7] px-3 py-1 text-xs text-[#03aa00]">{{ __('platform::dashboard_home.partner.delta', ['value' => ($delta >= 0 ? '+' : '').rtrim(rtrim(number_format($delta, 1), '0'), '.').'%']) }}</span>
                @endif
            </div>
            <div class="grid gap-3 rounded-[12px] bg-[#232323] p-3">
                <span class="flex items-center gap-2 text-sm text-[#c1c1c1]"><span class="grid size-8 place-items-center rounded-[8px] bg-[#3a2212] text-primary"><x-ui::icon name="users" :size="18" /></span>{{ __('platform::dashboard_home.partner.traders') }}</span>
                <strong class="text-2xl font-semibold sm:text-[32px]" dir="ltr">{{ $number($partner['traders'] ?? 0) }}</strong>
                <span class="justify-self-start rounded-full bg-[#dcfce7] px-3 py-1 text-xs text-[#03aa00]">{{ trans_choice('platform::dashboard_home.partner.active', $partner['active_traders'] ?? 0, ['count' => $number($partner['active_traders'] ?? 0)]) }}</span>
            </div>
            <div class="col-span-2 grid gap-3 rounded-[12px] bg-[#232323] p-3">
                <span class="flex items-center gap-2 text-sm text-[#c1c1c1]"><span class="grid size-8 place-items-center rounded-[8px] bg-[#13301b] text-[#03aa00]"><x-ui::icon name="gift" :size="18" /></span>{{ __('platform::dashboard_home.partner.reward') }}</span>
                <strong class="text-2xl font-semibold sm:text-[32px]" dir="ltr">{{ $partner['balance'] }}</strong>
                <div class="flex items-center justify-between gap-3">
                    <span @class(['rounded-full px-3 py-1 text-xs', 'bg-[#dcfce7] text-[#03aa00]' => $partner['can_withdraw'] ?? false, 'bg-white/10 text-[#c1c1c1]' => ! ($partner['can_withdraw'] ?? false)])>{{ ($partner['can_withdraw'] ?? false) ? __('platform::dashboard_home.partner.ready') : __('platform::dashboard_home.partner.not_ready') }}</span>
                    <a href="{{ $partner['url'] }}" class="inline-flex h-12 items-center gap-2 rounded-[8px] bg-white px-5 text-base font-medium text-primary hover:bg-white/90"><x-ui::icon name="wallet" :size="22" />{{ __('platform::dashboard_home.partner.withdraw') }}</a>
                </div>
            </div>
        </div>
    </section>
@endif
