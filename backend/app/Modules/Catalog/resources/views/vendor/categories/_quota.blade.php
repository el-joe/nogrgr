{{--
    Plan categories quota notice (decision #201), shared by Vendor › Categories and
    Settings › General: "All categories included in your plan", "N of M categories used"
    (+ pending additions), the at-limit reason with the upgrade link, or the over-the-limit
    info after a plan downgrade (existing categories are kept). $quota = StoreCategoryQuota::status().
--}}
@php
    $canUpgrade = (bool) auth('vendor')->user()?->can('finance.subscription.view');
@endphp
@if ($quota['all'])
    <p class="flex items-start gap-2 rounded-control bg-success-bg px-3 py-2 text-sm text-success" data-category-quota="all">
        <x-ui::icon name="check" :size="16" class="mt-0.5 shrink-0" />
        <span>{{ __('catalog::category_quota.all') }}</span>
    </p>
@elseif ($quota['limit'] !== null)
    <div class="grid gap-2" data-category-quota="{{ $quota['over'] ? 'over' : ($quota['at_limit'] ? 'full' : 'open') }}">
        <p class="text-sm font-medium {{ $quota['at_limit'] ? 'text-danger' : 'text-ink' }}">
            {{ __('catalog::category_quota.used', ['used' => number_format($quota['projected']), 'limit' => number_format($quota['limit'])]) }}
            @if ($quota['pending'] > 0)
                <span class="font-normal text-ink-muted">· {{ trans_choice('catalog::category_quota.pending', $quota['pending'], ['count' => $quota['pending']]) }}</span>
            @endif
        </p>
        @if ($quota['over'] || $quota['at_limit'])
            <p class="flex items-start gap-2 rounded-control bg-warning-bg px-3 py-2 text-sm text-warning" role="status">
                <x-ui::icon name="info" :size="16" class="mt-0.5 shrink-0" />
                <span>
                    {{ $quota['over']
                        ? trans_choice('catalog::category_quota.over', $quota['limit'], ['count' => $quota['limit'], 'used' => $quota['used']])
                        : \App\Modules\Catalog\Services\StoreCategoryQuota::message($quota['limit']) }}
                    @if ($canUpgrade)
                        <a class="font-medium underline" href="{{ vendor_route('finance.subscription') }}">{{ __('catalog::category_quota.upgrade') }}</a>
                    @endif
                </span>
            </p>
        @endif
    </div>
@endif
