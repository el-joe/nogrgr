{{--
    Souqify footer (Figma 1:81429; v1 navy #000C20 with a blue link bar, v2–v6 grey #3B3B3B —
    colours from the variant tokens): store logo / name, about text (the store's own, else the
    tagline), "Connect with <store>" + the store's social profiles (Appearance › Social links,
    VEN-034f; Figma icons where the Figma has them), link columns (store pages + catalog
    links), "We accept" (card images of the store's gateways), legal bar, copyright. The
    Figma's ELORA brand is not used: logo and name are the tenant's own.
--}}
@props(['columns' => [], 'legal' => [], 'name', 'copyright' => null])
@php
    $appearance = app(\App\Modules\Storefront\Services\Appearance\StorefrontAppearance::class);
    $social = $appearance->socialLinks();
    $badges = app(\App\Modules\Storefront\Services\Catalog\StorefrontShell::class)->paymentBadges(wallets: true);
    $cardArt = ['visa', 'mastercard', 'applepay', 'fawry'];
    $figmaSocial = ['social-facebook', 'social-x', 'social-instagram', 'social-youtube', 'social-linkedin'];
@endphp
<footer class="sq-footer mt-auto text-white" aria-label="{{ __st('shell.footer.label') }}">
    <div class="sq-footer-main" data-reveal-stagger>
        <div class="grid content-start gap-4" data-reveal="fade-up">
            <x-sf::logo :tone="app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme()->variant > 1 ? 'light' : 'accent'" size="md" class="justify-self-start" />
            <p class="sq-footer-about">{{ $appearance->aboutText() ?: __st('souqify.footer.tagline') }}</p>
            @if ($social)
                <p class="mt-4 text-base font-medium">{{ __st('shell.footer.connect', ['name' => $name]) }}</p>
                <ul class="flex flex-wrap items-center gap-4" role="list">
                    @foreach ($social as $profile)
                        <li>
                            <a href="{{ $profile['url'] }}" target="_blank" rel="noopener me" class="sq-social mo-press" aria-label="{{ $profile['label'] }}" title="{{ $profile['label'] }}">
                                @if (in_array($profile['icon'], $figmaSocial, true))
                                    <span class="sq-ico sq-ico-{{ $profile['icon'] }}" aria-hidden="true"></span>
                                @else
                                    <x-ui::icon :name="$profile['icon']" :size="24" />
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        @if ($columns)
            <div class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:gap-0" data-reveal="fade-up">
                @foreach ($columns as $column)
                    <div class="grid content-start gap-4 lg:pe-4">
                        <h2 class="text-xl font-medium max-lg:text-lg">{{ $column['title'] }}</h2>
                        <ul class="grid gap-5 max-lg:gap-3" role="list">
                            @foreach ($column['links'] as $link)<li><a href="{{ $link['url'] }}" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif class="sq-footer-link">{{ $link['title'] }}</a></li>@endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
        @if ($badges)
            <div class="grid content-center gap-3 lg:col-start-3" data-reveal="fade-up">
                <p class="text-base font-semibold">{{ __st('souqify.footer.we_accept') }}</p>
                <ul class="flex flex-wrap gap-3" role="list">
                    @foreach ($badges as $badge)
                        <li class="sq-pay" title="{{ __st('shell.payments.'.$badge) }}">
                            @if (in_array($badge, $cardArt, true))
                                <img src="{{ Vite::asset('resources/images/payments/'.$badge.'.avif') }}" alt="{{ __st('shell.payments.'.$badge) }}" width="56" height="37" loading="lazy" decoding="async">
                            @else
                                <span>{{ __st('shell.payments.'.$badge) }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @if ($legal)
        <nav class="sq-footer-bar" aria-label="{{ __st('shell.footer.legal') }}">
            <div class="mx-auto flex max-w-[1440px] flex-wrap justify-center gap-x-[88px] gap-y-2 px-6 py-3.5 text-sm tracking-[0.5px] max-lg:gap-x-8">
                @foreach ($legal as $link)<a href="{{ $link['url'] }}" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif class="hover:underline">{{ $link['title'] }}</a>@endforeach
            </div>
        </nav>
    @endif
    <div class="sq-footer-bottom py-4 text-center text-sm tracking-[0.5px]">
        <p>{{ $copyright ?? __st('shell.footer.copyright', ['year' => now()->year, 'name' => $name]) }}</p>
    </div>
</footer>
{{-- One variant picker per Souqify page, shared by every card's cart button (catalog/variant-picker.js). --}}
<x-sf::variant-picker theme="elora" />
