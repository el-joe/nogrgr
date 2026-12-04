{{--
    Account › Credit balance (Ecommet account menu, 1:1833): balance card + transaction ledger.
    Inputs: $balance (formatted), $has_balance, $entries, $page, $seo. Amounts: USD minor units, display-converted.
--}}
<x-sf::account.layout :title="__st('menu.credit.title')" active="credit" page="credit" :seo="$seo">
    <section class="sf-card grid gap-1 p-5" data-reveal="fade-up">
        <p class="text-sm text-sf-muted">{{ __st('menu.credit.available') }}</p>
        <p class="text-3xl font-semibold leading-10 text-sf-ink" dir="ltr" data-credit-balance>{{ $balance }}</p>
        <p class="text-xs leading-4 text-sf-muted">{{ __st('menu.credit.hint') }}</p>
    </section>

    <section class="grid grid-cols-1 gap-3" aria-labelledby="sf-credit-history">
        <h2 id="sf-credit-history" class="text-base font-semibold text-sf-ink">{{ __st('menu.credit.history') }}</h2>
        @forelse ($entries as $entry)
            <article class="sf-card flex items-center gap-3 p-4" data-reveal="fade-up">
                <span class="grid size-9 shrink-0 place-items-center rounded-full {{ $entry['credit'] ? 'bg-sf-success-bg text-sf-success' : 'bg-sf-danger-bg text-sf-danger' }}"><x-ui::icon :name="$entry['credit'] ? 'plus' : 'minus'" :size="18" /></span>
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <h3 class="text-sm font-medium text-sf-ink">{{ __st('menu.credit.types.'.$entry['type']) }}</h3>
                    <p class="truncate text-xs text-sf-muted">{{ $entry['note'] ?: $entry['date']->translatedFormat('M d, Y') }}</p>
                </div>
                <div class="grid shrink-0 justify-items-end gap-0.5">
                    <p class="text-sm font-semibold {{ $entry['credit'] ? 'text-sf-success' : 'text-sf-danger' }}" dir="ltr">{{ $entry['amount'] }}</p>
                    <p class="text-xs text-sf-muted">{{ __st('menu.credit.balance_after', ['amount' => $entry['balance']]) }}</p>
                </div>
            </article>
        @empty
            <x-sf::order.empty icon="credit-card" :title="__st('menu.credit.empty_title')" :text="__st('menu.credit.empty_text')" data-reveal="fade-up" />
        @endforelse
    </section>

    <x-sf::order.pagination :page="$page" />
</x-sf::account.layout>
