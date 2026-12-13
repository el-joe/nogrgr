{{--
    Elora footer (Figma "Elora Variants" footer 1:26977 / phone m 1:21125 bottom): #3A3A3A block —
    store logo, "We accept" payment badges (the store's gateways) at the start, link columns
    (store pages + catalog links) at the end; grey legal bar; dark copyright bar. Phones: centred
    logo, two-column links. The store's about line and social icons (Appearance, VEN-034e/f) sit under the logo.
--}}
@props(['columns' => [], 'legal' => [], 'name', 'copyright' => null])
{{-- v1 (1:15433), Bloom v2 (1:26977) and Noir v3 (1:27463) and Coral v4 (1:28049) Breeze v5 (1:28991) and Velvet v6 (Footer 1:29864 / m 1:26483) place the same Figma Footer component. --}}
@if (in_array(app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme()->variant, [1, 2, 3, 4, 5, 6], true))
    <x-sf::footer.elora-v1 :columns="$columns" :legal="$legal" :name="$name" :copyright="$copyright" />
@else
<footer class="elo-footer mt-auto text-white" aria-label="{{ __st('shell.footer.label') }}">
    <div class="mx-auto grid max-w-[1440px] gap-10 px-6 py-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:px-[152px]">
        <div class="grid content-start gap-6 max-lg:justify-items-center">
            <x-sf::logo tone="light" size="lg" />
            <x-sf::footer.social class="max-lg:justify-items-center max-lg:text-center" />
            <div class="grid gap-3 max-lg:justify-items-center">
                <p class="text-base font-medium">{{ __st('elora.footer.we_accept') }}</p>
                <x-sf::cart.pay-badges class="elo-footer-badges" />
            </div>
        </div>
        @if ($columns)
            <div class="grid grid-cols-2 gap-x-8 gap-y-8 sm:grid-cols-3 lg:justify-items-end">
                @foreach ($columns as $column)
                    <div class="grid content-start gap-4">
                        <h2 class="text-xl font-medium max-lg:text-base">{{ $column['title'] }}</h2>
                        <ul class="grid gap-3" role="list">
                            @foreach ($column['links'] as $link)<li><a href="{{ $link['url'] }}" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif class="text-sm text-white/90 transition hover:text-white hover:underline">{{ $link['title'] }}</a></li>@endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    @if ($legal)
        <nav class="bg-[#4d4d4d]" aria-label="{{ __st('shell.footer.legal') }}">
            <div class="mx-auto flex max-w-[1440px] flex-wrap justify-center gap-x-24 gap-y-2 px-6 py-3 text-sm max-lg:gap-x-10">
                @foreach ($legal as $link)<a href="{{ $link['url'] }}" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif class="hover:underline">{{ $link['title'] }}</a>@endforeach
            </div>
        </nav>
    @endif
    <div class="bg-[#262626] py-3 text-center text-sm max-lg:pb-24">
        <p>{{ $copyright ?? __st('shell.footer.copyright', ['year' => now()->year, 'name' => $name]) }}</p>
    </div>
</footer>
@endif
{{-- One variant picker per Elora page, shared by every card's cart button (catalog/variant-picker.js). --}}
<x-sf::variant-picker theme="elora" />
