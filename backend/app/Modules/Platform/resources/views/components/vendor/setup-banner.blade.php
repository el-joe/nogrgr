{{--
    Soft setup gate (decision #159): instead of the old forced redirects, a page that
    depends on an unfinished setup step shows this banner linking to that step (Theme on
    Products, PaymentReadiness on Orders). Renders nothing once the step is done.
    <x-vendor::setup-banner :step="\App\Modules\Platform\Enums\SetupStep::Theme" />
--}}
@props(['step'])
@php
    /** @var \App\Modules\Platform\Enums\SetupStep $step */
    $store = tenant();
    $item = $store instanceof \App\Modules\Platform\Models\Tenant
        ? app(\App\Modules\Platform\Services\OnboardingService::class)->openStep($store, $step)
        : null;
@endphp
@if ($item)
    <div {{ $attributes->class(['flex flex-wrap items-center gap-3 rounded-control border border-warning/30 bg-warning-bg px-4 py-3 text-[13px] text-ink']) }} role="status" data-setup-banner="{{ $step->value }}">
        <x-ui::icon :name="$step->icon()" :size="18" class="shrink-0 text-warning" />
        <p class="min-w-0 flex-1">
            <span class="font-semibold">{{ __('platform::onboarding.banner.'.$step->value.'.title') }}</span>
            <span class="text-ink-secondary">{{ __('platform::onboarding.banner.'.$step->value.'.body') }}</span>
        </p>
        <a href="{{ $item->url ?? vendor_route('onboarding', ['tab' => 'checklist']) }}" class="inline-flex items-center gap-1 font-medium text-ink-brand hover:underline">
            {{ $item->url ? __('platform::onboarding.banner.'.$step->value.'.action') : __('platform::onboarding.banner.checklist') }}<x-ui::icon name="chevron-right" :size="14" data-flip />
        </a>
    </div>
@endif
