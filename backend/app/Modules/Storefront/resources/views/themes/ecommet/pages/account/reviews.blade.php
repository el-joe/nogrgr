{{--
    Account › Your reviews (Ecommet account menu, 1:1833): the customer's reviews with their moderation
    state, delivered items still waiting for a review, delete own review.
    Inputs: $rows, $waiting, $page, $seo.
--}}
@php $tones = ['approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', 'hidden' => 'info']; @endphp
<x-sf::account.layout :title="__st('menu.reviews.title')" active="reviews" page="reviews" :seo="$seo">
    @if ($waiting && $page->currentPage() === 1)
        <section class="grid grid-cols-1 gap-3" aria-labelledby="sf-waiting-title">
            <h2 id="sf-waiting-title" class="text-base font-semibold text-sf-ink">{{ __st('menu.reviews.waiting_title') }}</h2>
            @foreach ($waiting as $line)
                <article class="sf-card flex items-center gap-3 p-3" data-reveal="fade-up">
                    <x-sf::order.thumb :src="$line['image']" :size="48" />
                    <div class="grid min-w-0 flex-1 gap-0.5">
                        <h3 class="truncate text-sm font-medium text-sf-ink">{{ $line['name'] }}</h3>
                        <p class="text-xs text-sf-muted">{{ __st('menu.reviews.delivered_on', ['date' => $line['date']->translatedFormat('M d, Y')]) }}</p>
                    </div>
                    <a href="{{ $line['order'] }}" class="sf-btn sf-btn-outline min-h-8 shrink-0 px-4 text-xs">{{ __st('menu.reviews.write') }}</a>
                </article>
            @endforeach
        </section>
    @endif

    <div class="grid grid-cols-1 gap-4">
        @forelse ($rows as $review)
            <article class="sf-card grid gap-3 p-4" data-reveal="fade-up">
                <div class="flex items-start gap-3">
                    <x-sf::order.thumb :src="$review['image']" :size="48" />
                    <div class="grid min-w-0 flex-1 gap-1">
                        <h2 class="truncate text-sm font-medium leading-5 text-sf-ink">{{ $review['name'] }}</h2>
                        <p class="flex flex-wrap items-center gap-x-2 text-xs text-sf-muted">
                            <span class="flex text-sf-warning" role="img" aria-label="{{ __st('menu.reviews.stars', ['rating' => $review['rating']]) }}">
                                @for ($i = 1; $i <= 5; $i++)<x-ui::icon name="star" :size="14" @class(['fill-current' => $i <= $review['rating'], 'text-sf-line' => $i > $review['rating']]) />@endfor
                            </span>
                            {{ __st('menu.reviews.reviewed_on', ['date' => $review['date']->translatedFormat('M d, Y')]) }}
                        </p>
                    </div>
                    <x-sf::order.badge :tone="$tones[$review['status']] ?? 'info'">{{ __st('menu.status.'.$review['status']) }}</x-sf::order.badge>
                </div>
                @if ($review['title'])<p class="text-sm font-medium text-sf-ink">{{ $review['title'] }}</p>@endif
                <p class="whitespace-pre-line break-words text-sm leading-5 text-sf-muted">{{ $review['comment'] }}</p>
                @if ($review['note'])<p class="rounded-lg bg-sf-warning-bg px-3 py-2 text-xs text-sf-ink">{{ $review['note'] }}</p>@endif
                <div class="flex flex-wrap items-center gap-3">
                    @if ($review['url'])<a href="{{ $review['url'] }}" class="sf-btn sf-btn-outline min-h-8 px-4 text-xs">{{ __st('menu.reviews.view_product') }}</a>@endif
                    <form method="POST" action="{{ route('storefront.account.reviews.destroy', $review['id']) }}" data-confirm="{{ __st('menu.reviews.delete_confirm') }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-1.5 text-xs font-medium text-sf-danger hover:underline"><x-ui::icon name="trash" :size="16" />{{ __st('menu.reviews.delete') }}</button>
                    </form>
                </div>
            </article>
        @empty
            @unless ($waiting)
                <x-sf::order.empty icon="message" :title="__st('menu.reviews.empty_title')" :text="__st('menu.reviews.empty_text')" :action="__st('menu.reviews.empty_action')" :href="route('storefront.orders.index', ['status' => 'delivered'])" data-reveal="fade-up" />
            @endunless
        @endforelse
    </div>

    <x-sf::order.pagination :page="$page" />
</x-sf::account.layout>
