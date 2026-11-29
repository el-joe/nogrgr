{{--
    Souqify trust strip. style="icons" (v1 1:73210 / m 1:77915: amber bar with the Figma 3D
    icons; phone: blue wave band with the white line icons — four items) or "marquee" (v2–v6:
    variant-coloured strip, icon + title + subtitle). Both run as an infinite marquee
    (draggable, pauses on hover / touch / focus / off-screen, RTL, static with reduced
    motion). Texts are store static texts (souqify.features.*).
--}}
@props(['style' => 'marquee'])
@php
    $items = $style === 'icons'
        ? [['lock', 'privacy'], ['card', 'payments'], ['check', 'recovery'], ['truck', 'shipping']]
        : [['truck', 'shipping'], ['lifebuoy', 'support'], ['shield', 'secure'], ['box', 'money_back']];
@endphp
<section @class(['sq-features mo-marquee', 'sq-features-icons' => $style === 'icons']) data-marquee='{"speed":34}' aria-label="{{ __st('souqify.features.label') }}">
    <div class="mo-marquee-lane">
        <ul @class(['flex shrink-0 items-center', 'gap-12 pe-12 max-lg:gap-6 max-lg:pe-6' => $style === 'icons', 'gap-[120px] pe-[120px] max-lg:gap-8 max-lg:pe-8' => $style !== 'icons']) role="list" data-marquee-track>
            @foreach ($items as [$icon, $key])
                <li @class(['flex shrink-0 items-center', 'gap-3 max-lg:gap-1' => $style === 'icons', 'gap-4 max-lg:gap-2' => $style !== 'icons'])>
                    @if ($style === 'icons')
                        <span class="sq-fico sq-fico-{{ $key }}" aria-hidden="true"></span>
                    @else
                        <span class="sq-features-icon"><x-ui::icon :name="$icon" :size="32" class="max-lg:size-4" /></span>
                    @endif
                    <span class="sq-features-text grid">
                        <span class="sq-features-title">{{ __st('souqify.features.'.$key.'.title') }}</span>
                        @if ($style !== 'icons')<span class="sq-features-body">{{ __st('souqify.features.'.$key.'.body') }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
