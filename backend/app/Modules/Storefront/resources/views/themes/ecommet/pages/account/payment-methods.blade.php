{{--
    Account › Payment methods (Ecommet account menu, 1:1833): saved gateway tokens (brand, last 4, expiry;
    default, remove) and the methods the store accepts. No card numbers are stored or shown.
    Inputs: $methods, $accepted, $seo.
--}}
<x-sf::account.layout :title="__st('menu.payments.title')" active="payments" page="payments" :seo="$seo">
    <section class="grid grid-cols-1 gap-3" aria-labelledby="sf-saved-cards">
        <h2 id="sf-saved-cards" class="text-base font-semibold text-sf-ink">{{ __st('menu.payments.saved') }}</h2>
        @forelse ($methods as $method)
            <article class="sf-card flex flex-wrap items-center gap-3 p-4" data-reveal="fade-up">
                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-[#f6f6f6] text-sf-ink"><x-ui::icon name="credit-card" :size="22" /></span>
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <h3 class="flex flex-wrap items-center gap-2 text-sm font-medium text-sf-ink">
                        <span class="capitalize">{{ $method['brand'] }}</span> <span dir="ltr">•••• {{ $method['last4'] }}</span>
                        @if ($method['default'])<x-sf::order.badge tone="success">{{ __st('menu.payments.default') }}</x-sf::order.badge>@endif
                        @if ($method['expired'])<x-sf::order.badge tone="danger">{{ __st('menu.payments.expired') }}</x-sf::order.badge>@endif
                    </h3>
                    <p class="text-xs text-sf-muted">{{ __st('menu.payments.expires', ['date' => $method['expiry']]) }}</p>
                </div>
                <div class="flex items-center gap-3">
                    @unless ($method['default'])
                        <form method="POST" action="{{ route('storefront.account.payment-methods.default', $method['id']) }}">@csrf @method('PATCH')
                            <button type="submit" class="sf-btn sf-btn-outline min-h-8 px-4 text-xs">{{ __st('menu.payments.make_default') }}</button>
                        </form>
                    @endunless
                    <form method="POST" action="{{ route('storefront.account.payment-methods.destroy', $method['id']) }}" data-confirm="{{ __st('menu.payments.remove_confirm') }}">@csrf @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-1.5 text-xs font-medium text-sf-danger hover:underline"><x-ui::icon name="trash" :size="16" />{{ __st('menu.payments.remove') }}</button>
                    </form>
                </div>
            </article>
        @empty
            <x-sf::order.empty icon="wallet" :title="__st('menu.payments.empty_title')" :text="__st('menu.payments.empty_text')" data-reveal="fade-up" />
        @endforelse
    </section>

    <section class="grid grid-cols-1 gap-3" aria-labelledby="sf-accepted">
        <h2 id="sf-accepted" class="text-base font-semibold text-sf-ink">{{ __st('menu.payments.accepted') }}</h2>
        <div class="sf-card grid gap-3 p-4" data-reveal="fade-up">
            @forelse ($accepted as $gateway)
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-medium text-sf-ink">{{ $gateway['name'] }}</p>
                    @foreach ($gateway['badges'] as $badge)<span class="rounded-full border border-sf-line px-2.5 py-0.5 text-xs text-sf-muted">{{ $badge['label'] }}</span>@endforeach
                </div>
            @empty
                <p class="text-sm text-sf-muted">{{ __st('menu.payments.accepted_empty') }}</p>
            @endforelse
            <p class="flex items-center gap-2 text-xs text-sf-muted"><x-ui::icon name="shield" :size="16" />{{ __st('menu.payments.secure') }}</p>
        </div>
    </section>
</x-sf::account.layout>
