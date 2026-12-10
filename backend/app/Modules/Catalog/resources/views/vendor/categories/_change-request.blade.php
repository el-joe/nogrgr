{{--
    "Your selling categories" (VEN-017, decision #74): the platform categories the store may
    sell (selling_category_ids) as chips, the pending tenant change request (if any) and
    "Request category change" → large modal with the addable central categories and the
    current ones to remove (Select2) and an optional reason; POST $changeRequestUrl
    {category_ids[]?, remove_ids[]?, reason?} sends a tenant change request for admin approval
    (the page reloads with the pending state).
    Plan quota (decision #201): counter / all-included / over-limit notice; at the limit adding
    is disabled with the reason (removing stays possible; the notice carries the upgrade link).
    Data: $categoryChange {current, options, pending, quota}, $changeRequestUrl (null without manage).
--}}
@php
    $current = $categoryChange['current'] ?? [];
    $options = $categoryChange['options'] ?? [];
    $pending = $categoryChange['pending'] ?? null;
    $quota = $categoryChange['quota'] ?? null;
    $allIncluded = (bool) ($quota['all'] ?? false);
    $atLimit = (bool) ($quota['at_limit'] ?? false);
    $canRequest = ($options !== [] && ! $atLimit) || $current !== [];
@endphp
<section class="vnd-change-card" aria-labelledby="category-change-title" data-reveal="fade-up">
    <div class="grid min-w-0 gap-3">
        <div class="grid gap-1">
            <h2 id="category-change-title" class="text-lg font-semibold text-ink sm:text-xl">{{ __('catalog::taxonomy.change_request.title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('catalog::taxonomy.change_request.subtitle') }}</p>
        </div>
        @if ($current === [])
            <p class="text-sm text-ink-muted">{{ __('catalog::taxonomy.change_request.none') }}</p>
        @else
            <ul class="flex flex-wrap gap-2" aria-label="{{ __('catalog::taxonomy.change_request.title') }}">
                @foreach ($current as $name)
                    <li class="rounded-full bg-subtle px-3 py-1 text-sm text-ink">{{ $name }}</li>
                @endforeach
            </ul>
        @endif
        @if ($quota)
            @include('catalog::vendor.categories._quota', ['quota' => $quota])
        @endif
        @if ($pending)
            <div class="flex flex-wrap items-center gap-2 rounded-control bg-warning-bg px-3 py-2 text-sm text-warning" data-change-pending>
                <x-ui::icon name="clock" :size="16" />
                <span class="font-medium">{{ __('catalog::taxonomy.change_request.pending') }}</span>
                @if ($pending['add'] !== [])
                    <span>{{ __('catalog::taxonomy.change_request.pending_add', ['names' => implode(', ', $pending['add'])]) }}</span>
                @endif
                @if ($pending['remove'] !== [])
                    <span>{{ __('catalog::taxonomy.change_request.pending_remove', ['names' => implode(', ', $pending['remove'])]) }}</span>
                @endif
                @if ($pending['created_at'])
                    <span class="text-ink-muted">· {{ \Illuminate\Support\Carbon::parse($pending['created_at'])->translatedFormat('j M Y') }}</span>
                @endif
            </div>
        @endif
    </div>
    @if ($changeRequestUrl && ! $pending && ! $allIncluded)
        @if ($canRequest)
            <button type="button" class="vnd-cta vnd-cta-outline w-full shrink-0 sm:w-[260px]" data-overlay-open="category-change-modal"><x-ui::icon name="layers" :size="22" />{{ __('catalog::taxonomy.change_request.open') }}</button>
        @elseif ($atLimit && $options !== [])
            <button type="button" class="vnd-cta vnd-cta-outline w-full shrink-0 cursor-not-allowed opacity-50 sm:w-[260px]" disabled aria-disabled="true" aria-describedby="category-quota-reason" title="{{ \App\Modules\Catalog\Services\StoreCategoryQuota::message((int) $quota['limit']) }}"><x-ui::icon name="layers" :size="22" />{{ __('catalog::taxonomy.change_request.open') }}</button>
            <span id="category-quota-reason" class="sr-only">{{ \App\Modules\Catalog\Services\StoreCategoryQuota::message((int) $quota['limit']) }}</span>
        @else
            <p class="text-sm text-ink-muted sm:max-w-[260px] sm:text-end">{{ __('catalog::taxonomy.change_request.all_added') }}</p>
        @endif
    @endif
</section>

@if ($changeRequestUrl && ! $pending && ! $allIncluded && $canRequest)
    <x-ui::modal id="category-change-modal" :title="__('catalog::taxonomy.change_request.modal_title')" :subtitle="__('catalog::taxonomy.change_request.modal_subtitle')" close-on-success>
        <form id="category-change-form" method="POST" action="{{ $changeRequestUrl }}" class="grid gap-4" data-ajax novalidate>
            @csrf
            @if ($options !== [])
                <x-ui::select name="category_ids" multiple :label="__('catalog::taxonomy.change_request.categories_label')" :options="$options" :placeholder="__('catalog::taxonomy.change_request.categories_placeholder')" :disabled="$atLimit" :helper="$atLimit ? __('catalog::category_quota.add_disabled') : null" />
            @endif
            @if ($current !== [])
                <x-ui::select name="remove_ids" multiple :label="__('catalog::taxonomy.change_request.remove_label')" :options="$current" :placeholder="__('catalog::taxonomy.change_request.remove_placeholder')" :helper="__('catalog::taxonomy.change_request.remove_note')" />
            @endif
            <x-ui::textarea name="reason" :label="__('catalog::taxonomy.change_request.reason_label')" :placeholder="__('catalog::taxonomy.change_request.reason_placeholder')" maxlength="1000" rows="4" />
        </form>
        <x-slot:note>{{ __('catalog::taxonomy.change_request.note') }}</x-slot:note>
        <x-slot:footer>
            <x-ui::button type="submit" form="category-change-form" icon="upload">{{ __('catalog::taxonomy.change_request.submit') }}</x-ui::button>
            <x-ui::button variant="secondary" data-overlay-close>{{ __('catalog::taxonomy.products.cancel') }}</x-ui::button>
        </x-slot:footer>
    </x-ui::modal>
@endif
