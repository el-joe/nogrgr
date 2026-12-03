{{--
    Vendor › Settings › Payment readiness (VEN-078b, decision #183; old "Payment
    readiness" page). Read-only report built from the vendor panel components: summary
    (score + progress), then one card per group with a row per check — state, what was
    found and a link to the page that fixes it. States: no gateway offered by the platform
    (empty), everything in place (OK), open items (attention).
    @var \App\Modules\Commerce\DTOs\Payments\PaymentReadinessReport $report
--}}
@php
    $groupIcons = ['gateways' => 'credit-card', 'payouts' => 'building'];
    $ready = $report->isReady();
@endphp
<x-vendor::layout :title="__('commerce::readiness.title')" page="vendor-orders">
    <div class="grid gap-6" data-payment-readiness data-state="{{ ! $report->offered ? 'empty' : ($ready ? 'ok' : 'attention') }}">
        <x-ui::page-header :title="__('commerce::readiness.title')" :subtitle="__('commerce::readiness.subtitle')" :breadcrumbs="[__('navigation.admin.settings') => null, __('commerce::readiness.title') => null]">
            @can('settings.payment-gateways.view')
                <x-slot:actions>
                    <x-ui::button variant="secondary" icon="credit-card" :href="vendor_route('settings.payment-gateways.index')">{{ __('commerce::gateways.title') }}</x-ui::button>
                </x-slot:actions>
            @endcan
        </x-ui::page-header>

        @if (! $report->offered)
            <x-ui::card>
                <x-ui::empty-state icon="credit-card" :title="__('commerce::gateways.none_title')" :description="__('commerce::gateways.none_description')" />
            </x-ui::card>
        @else
            <x-ui::card>
                <div class="flex flex-wrap items-center gap-4">
                    <span @class(['grid size-12 shrink-0 place-items-center rounded-control', 'bg-success-bg text-success' => $ready, 'bg-warning-bg text-warning' => ! $ready])>
                        <x-ui::icon :name="$ready ? 'check-circle' : 'alert-triangle'" :size="24" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="ui-card-title font-semibold text-ink">{{ $ready ? __('commerce::readiness.summary.ok_title') : trans_choice('commerce::readiness.summary.attention_title', $report->attention(), ['count' => $report->attention()]) }}</h2>
                        <p class="text-sm text-ink-secondary">{{ $ready ? __('commerce::readiness.summary.ok_body') : __('commerce::readiness.summary.attention_body') }}</p>
                    </div>
                    <x-ui::badge :tone="$ready ? 'success' : 'warning'" dot>{{ __('commerce::readiness.summary.score', ['done' => $report->passed(), 'total' => $report->total()]) }}</x-ui::badge>
                </div>
                <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $report->percent() }}" aria-label="{{ __('commerce::readiness.summary.progress') }}">
                    <span class="vnd-progress-fill block h-full rounded-full bg-primary" style="--vnd-progress: {{ $report->percent() }}%"></span>
                </div>
            </x-ui::card>

            <div class="grid items-start gap-6 xl:grid-cols-2">
                @foreach ($report->groups as $group => $checks)
                    <x-ui::card class="content-start" data-readiness-group="{{ $group }}">
                        <div class="mb-2 flex items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-control bg-subtle text-ink-secondary"><x-ui::icon :name="$groupIcons[$group] ?? 'shield'" :size="20" /></span>
                            <div>
                                <h2 class="ui-card-title font-semibold text-ink">{{ __('commerce::readiness.groups.'.$group.'.title') }}</h2>
                                <p class="text-xs text-ink-secondary">{{ __('commerce::readiness.groups.'.$group.'.subtitle') }}</p>
                            </div>
                        </div>
                        <ul class="divide-y divide-line">
                            @foreach ($checks as $check)
                                <li class="flex flex-wrap items-start gap-3 py-3.5" data-readiness-check="{{ $check->key }}" data-state="{{ $check->state->value }}" @if ($check->optional) data-optional @endif>
                                    <span @class([
                                        'grid size-8 shrink-0 place-items-center rounded-control',
                                        'bg-success-bg text-success' => $check->state === \App\Modules\Commerce\Enums\ReadinessState::Ok,
                                        'bg-danger-bg text-danger' => $check->state === \App\Modules\Commerce\Enums\ReadinessState::Attention,
                                        'bg-subtle text-ink-secondary' => $check->state === \App\Modules\Commerce\Enums\ReadinessState::Optional,
                                    ])><x-ui::icon :name="$check->state->icon()" :size="16" /></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium text-ink">{{ __('commerce::readiness.checks.'.$check->key) }}</p>
                                        <p class="text-xs text-ink-secondary">{{ $check->detail }}</p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-3">
                                        @if ($check->optional && $check->state !== \App\Modules\Commerce\Enums\ReadinessState::Optional)
                                            <x-ui::badge tone="neutral" :dot="false">{{ \App\Modules\Commerce\Enums\ReadinessState::Optional->label() }}</x-ui::badge>
                                        @endif
                                        <x-ui::badge :tone="$check->state->tone()">{{ $check->state->label() }}</x-ui::badge>
                                        @if ($check->url !== null && $check->state !== \App\Modules\Commerce\Enums\ReadinessState::Ok)
                                            <a href="{{ $check->url }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-ink-brand hover:underline">{{ $check->action }}<x-ui::icon name="chevron-right" :size="14" data-flip /></a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </x-ui::card>
                @endforeach
            </div>
        @endif
    </div>
</x-vendor::layout>
