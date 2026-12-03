{{--
    "Create your Ad" Ad Studio modal (approved design 345:11453, decision #219) — the small
    include rendered once per page that offers it (products grid / card ⋯ menu, product
    pages, dashboard, opportunities, Marketing › AI Advertising Studio). A large panel modal
    (#207: min(1200px, 92vw), full-screen sheet < 640 px, focus trap, Escape) whose body,
    header strip and footer come from ONE remote fragment:
    GET vendor.marketing.ads.studio?product=<id>[&ad=<id>] (ai::vendor.ad-studio.studio).
    Openers: any [data-ad-studio-open] with data-product-id (and optional data-ad-id), or the
    generic remote-modal opener <button data-remote-modal="ad-studio-modal" data-url="…">.
    Behaviour: panels/vendor/ad-studio/studio.js. Hidden without marketing.ads.view.
--}}
@php($adStudio ??= null)
@if ($adStudio !== null)
    <x-ui::modal id="ad-studio-modal" :title="__('ai::ad_studio.studio.title')" subtitle=" " class="ads-modal" data-ad-studio data-studio-url="{{ vendor_route('marketing.ads.studio') }}">
        <x-slot:filters><div class="contents" data-remote-filters></div></x-slot:filters>
        @include('catalog::admin.partials.remote-states', ['error' => __('ai::ad_studio.studio.load_error')])
        <x-slot:note><span class="contents" data-remote-note></span></x-slot:note>
        <x-slot:footer>
            <div class="ads-footer" data-remote-footer>
                <x-ui::button variant="secondary" data-overlay-close>{{ __('ai::ad_studio.studio.close') }}</x-ui::button>
            </div>
        </x-slot:footer>
    </x-ui::modal>
@endif
