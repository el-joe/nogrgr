<span class="grid min-w-0">
    <span class="flex flex-wrap items-center gap-2 font-medium text-ink">{{ $currency->name }}@if ($currency->is_default)<x-ui::badge tone="success" data-default-currency>{{ __('localization::admin.currencies.default') }}</x-ui::badge>@endif</span>
    <span class="text-xs text-ink-secondary"><bdi dir="ltr">{{ $currency->code }}</bdi>@if ($currency->isBase()) · {{ __('localization::admin.currencies.base') }}@endif</span>
</span>
