{{--
    History panel of an action modal (design 341:11805 social / 342:12134 price, decision #218):
    the runs kept for the plan's history days, newest first — filled by
    product-actions/history.js from GET …/ai-history/{kind}. View shows the run's frozen
    results; Reuse settings / Re-run fill the form of the main tab; social runs can be deleted.
    $kind = social|price, $url, $days = kept days (null = kept).
--}}
<section class="grid gap-4" hidden data-pa-panel="history" data-history data-kind="{{ $kind }}" data-url="{{ $url }}"
    data-showing="{{ __('ai::actions.history.showing', ['shown' => '__SHOWN__', 'total' => '__TOTAL__']) }}"
    data-kept="{{ $days !== null ? __('ai::actions.history.kept', ['days' => $days]) : __('ai::actions.history.kept_forever') }}"
    data-yes="{{ __('ai::actions.yes') }}" data-no="{{ __('ai::actions.no') }}"
    data-delete-confirm="{{ __('ai::actions.history.delete_confirm') }}"
    aria-live="polite">
    <div class="grid gap-2" data-history-loading><x-ui::skeleton class="h-12" /><x-ui::skeleton class="h-12" /><x-ui::skeleton class="h-12" /></div>
    <div hidden data-history-empty>
        <x-ui::empty-state icon="aia-history" compact :title="__('ai::actions.history.empty_title')" :description="__('ai::actions.history.empty_'.$kind)" />
    </div>
    <div class="pa-table-wrap" hidden data-history-table>
        <table class="pa-table">
            <thead>
                <tr>
                    @if ($kind === 'social')
                        <th scope="col">{{ __('ai::actions.history.generated') }}</th>
                        <th scope="col">{{ __('ai::actions.history.networks') }}</th>
                        <th scope="col">{{ __('ai::actions.history.language') }}</th>
                        <th scope="col">{{ __('ai::actions.history.image') }}</th>
                        <th scope="col">{{ __('ai::actions.history.by') }}</th>
                    @else
                        <th scope="col">{{ __('ai::actions.history.fetched') }}</th>
                        <th scope="col">{{ __('ai::actions.history.countries') }}</th>
                        <th scope="col">{{ __('ai::actions.history.offers') }}</th>
                        <th scope="col">{{ __('ai::actions.history.median') }}</th>
                    @endif
                    <th scope="col">{{ __('ai::actions.history.status_col') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('ai::actions.history.actions') }}</span></th>
                </tr>
            </thead>
            <tbody data-history-rows></tbody>
        </table>
    </div>
    <p class="pa-muted" hidden data-history-footer></p>
    <div class="grid gap-4" hidden data-history-detail>
        <div class="flex items-center justify-between gap-3">
            <h3 class="pa-h3" data-detail-title></h3>
            <button type="button" class="pa-link-btn" data-detail-back>{{ __('ai::actions.history.back') }}</button>
        </div>
        <div class="grid gap-3" data-detail-body></div>
    </div>
    <span hidden data-history-texts
        data-view="{{ __('ai::actions.history.view') }}"
        data-reuse="{{ $kind === 'price' ? __('ai::actions.history.rerun') : __('ai::actions.history.reuse') }}"
        data-delete="{{ __('ui.delete') }}"
        data-detail="{{ __('ai::actions.history.detail', ['date' => '__DATE__']) }}"
        data-no-result="{{ __('ai::actions.history.no_result') }}"></span>
</section>
