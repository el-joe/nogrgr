{{--
    Vendor profile › Markup & affiliate commission (ADM-041d, Figma 72:51480): vendor
    markup % on the product price (0–1000, decision #162; not a split, so no platform
    share) and the affiliate commission % on the first payment. Stored as basis points.
--}}
@php
    $percentInput = fn (int $bps) => \App\Modules\Platform\Services\VendorProfileService::percentInput($bps);
@endphp
<x-ui::card :title="__('platform::vendors.commission.title')" :subtitle="__('platform::vendors.commission.hint')" id="vendor-commission" class="max-w-2xl">
    <form id="commission-form" method="POST" action="{{ route('admin.vendors.commission', $tenant->id) }}" @if ($canManage) data-ajax @endif class="grid gap-5" novalidate>
        @csrf
        @method('PUT')
        <x-ui::input name="profit_percent" type="number" step="0.01" min="0" max="1000" inputmode="decimal" :label="__('platform::vendors.fields.profit_percent')" :value="$percentInput($tenant->profit_percent_bps)" required dir="ltr" :disabled="! $canManage">
            <x-slot:suffix><span class="text-sm text-ink-muted">%</span></x-slot:suffix>
        </x-ui::input>
        <x-ui::input name="affiliate_commission_percent" type="number" step="0.01" min="0" max="100" inputmode="decimal" :label="__('platform::vendors.fields.affiliate_commission')" :helper="__('platform::vendors.commission.affiliate_hint')" :value="$percentInput($tenant->affiliate_commission_bps)" required dir="ltr" :disabled="! $canManage">
            <x-slot:suffix><span class="text-sm text-ink-muted">%</span></x-slot:suffix>
        </x-ui::input>
        @if ($canManage)
            <div class="flex justify-end">
                <x-ui::button type="submit" icon="check">{{ __('platform::vendors.commission.save') }}</x-ui::button>
            </div>
        @endif
    </form>
</x-ui::card>
