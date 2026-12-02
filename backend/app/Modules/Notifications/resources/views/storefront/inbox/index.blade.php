{{--
    Customer notifications ({store}/account/inbox, storefront shell spec section 5; Figma
    "Storefront additions" Ecommet 316:25903, Elora 315:25620, Souqify 316:27961 + empty,
    loading and RTL frames). Phones / tablets: the family's title bar (Ecommet: its one top
    bar, the title in the list header), the list header (unread chip · "Mark all read"), rows
    grouped by day; more rows load as the list end comes into view (skeleton while loading,
    error + retry). Desktop: the same column under a breadcrumb.
    Inputs: $items (list<CustomerInboxItemData>), $next (next page URL|null), $unread (int).
--}}
@php
    $family = \App\Modules\Storefront\Support\StorefrontTheme::family();
    $title = __st('inbox.title');
    $accountHome = Route::has('storefront.account.profile') ? route('storefront.account.profile') : null;
    $home = Route::has('storefront.home') ? route('storefront.home') : url('/');
@endphp
<x-sf::layout :title="$title" :mobile-title="$family === 'ecommet' ? null : $title" :back="$accountHome" nav="account" page="inbox">
    <div class="sf-inbox" data-sf-inbox data-family="{{ $family }}"
        data-text-unread="{{ __st('inbox.unread', ['count' => '__N__']) }}"
        data-text-caught-up="{{ __st('inbox.all_caught_up') }}"
        data-text-all-read="{{ __st('inbox.all_read') }}"
        data-text-error="{{ __st('inbox.error') }}">
        <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sf-inbox-crumbs">
            <ol>
                <li><a href="{{ $home }}">{{ __st('shell.home') }}</a><x-ui::icon name="chevron-right" :size="14" class="rtl:-scale-x-100" /></li>
                @if ($accountHome)<li><a href="{{ $accountHome }}">{{ __('identity::account.nav.label') }}</a><x-ui::icon name="chevron-right" :size="14" class="rtl:-scale-x-100" /></li>@endif
                <li aria-current="page">{{ $title }}</li>
            </ol>
        </nav>

        <div class="sf-inbox-head" data-reveal="fade-up">
            <div class="sf-inbox-head-start">
                <h1 @class(['sf-inbox-title', 'max-lg:sr-only' => $family !== 'ecommet'])>{{ $title }}</h1>
                <span @class(['sf-inbox-chip', 'is-clear' => $unread === 0]) data-inbox-chip aria-live="polite">{{ $unread > 0 ? __st('inbox.unread', ['count' => (string) $unread]) : __st('inbox.all_caught_up') }}</span>
            </div>
            <form method="POST" action="{{ route('storefront.account.inbox.read-all') }}" data-inbox-read-all>
                @csrf
                <button type="submit" class="sf-inbox-readall mo-press" @disabled($unread === 0)>
                    <x-ui::icon name="check-double" :size="18" />{{ __st('inbox.mark_all_read') }}
                </button>
            </form>
        </div>

        @if (session('status'))
            <x-sf::alert tone="success" class="sf-inbox-status">{{ session('status') }}</x-sf::alert>
        @endif

        @if ($items === [])
            <div class="sf-inbox-empty" data-reveal="fade-up">
                <span class="sf-inbox-empty-art" aria-hidden="true"><x-ui::icon name="bell" :size="40" /></span>
                <h2 class="sf-inbox-empty-title">{{ __st('inbox.empty_title') }}</h2>
                <p class="sf-inbox-empty-body">{{ __st('inbox.empty_body') }}</p>
                <a href="{{ $home }}" @class(['sf-inbox-empty-cta mo-press', 'eco-pill-dark' => $family === 'ecommet', 'sf-btn sf-btn-cta' => $family !== 'ecommet'])>{{ __st('inbox.continue_shopping') }}</a>
            </div>
        @else
            <div class="sf-inbox-list" data-inbox-list>
                @include('notifications::storefront.inbox._groups', ['items' => $items])
            </div>

            @if ($next)
                <div class="sf-inbox-more" data-inbox-more data-next="{{ $next }}">
                    <a href="{{ $next }}" class="sf-inbox-more-btn mo-press" data-inbox-more-btn>{{ __st('inbox.load_more') }}</a>
                </div>
            @endif

            <template data-inbox-skeleton>
                <div class="sf-inbox-skeleton" aria-hidden="true">
                    <span class="sf-inbox-sk sf-inbox-sk-label"></span>
                    <div class="sf-inbox-card">
                        @for ($i = 0; $i < 3; $i++)
                            <div class="sf-inbox-row">
                                <span class="sf-inbox-sk sf-inbox-sk-icon"></span>
                                <span class="sf-inbox-text">
                                    <span class="sf-inbox-sk sf-inbox-sk-title"></span>
                                    <span class="sf-inbox-sk sf-inbox-sk-line"></span>
                                    <span class="sf-inbox-sk sf-inbox-sk-time"></span>
                                </span>
                            </div>
                        @endfor
                    </div>
                    <span class="sr-only" role="status">{{ __st('inbox.loading') }}</span>
                </div>
            </template>

            <div class="sf-inbox-error" data-inbox-error role="alert" hidden>
                <x-ui::icon name="alert-triangle" :size="20" />
                <p>{{ __st('inbox.error') }}</p>
                <button type="button" class="sf-inbox-more-btn mo-press" data-inbox-retry>{{ __st('inbox.retry') }}</button>
            </div>
        @endif

        @if (Route::has('storefront.account.notifications'))
            <p class="sf-inbox-settings"><a href="{{ route('storefront.account.notifications') }}" class="sf-link">{{ __st('inbox.settings') }}</a></p>
        @endif
    </div>
</x-sf::layout>
