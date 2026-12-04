{{--
    Souqify trust strip. style="icons" (v1 1:73210 / m 1:77915: amber bar with the Figma 3D
    icons; phone: blue wave band with the white line icons — four items) or "marquee" (v2–v6:
    variant-coloured strip, icon + title + subtitle) or "fresh" (v2 1:81592 / m 1:78241: the
    marquee strip with the Figma line icons, local SVG exports in images/souqify/fresh) or "tech"
    (v3 1:82295 / m 1:78657: the same Figma icons — identical vectors in the Tech frame — on the
    teal strip, dark titles, light sub-lines) or "home" (v4 1:82803 / m 1:79002: the same Figma
    vectors on the green strip) or "kids" (v5 1:83164 / m 1:79323: the same Figma vectors on the
    #FFD428 strip, dark titles, grey sub-lines) or "style" (v6 1:83943 / m 1:79730: the same
    Figma vectors on the #FFD428 strip; phones: the #FF1A90 strip, white icons + titles split by
    white rules, no sub-lines, Figma phone order). All run as an infinite marquee
    (draggable, pauses on hover / touch / focus / off-screen, RTL, static with reduced
    motion). Texts are store static texts (souqify.features.*).
--}}
@props(['style' => 'marquee'])
@php
    $line = in_array($style, ['fresh', 'tech', 'home', 'kids', 'style'], true);
    $items = $style === 'icons'
        ? [['lock', 'privacy'], ['card', 'payments'], ['check', 'recovery'], ['truck', 'shipping']]
        : [['truck', 'shipping'], ['lifebuoy', 'support'], ['shield', 'secure'], ['box', 'money_back']];
    /* Figma icons of the Fresh strip (delivery-truck, headphones, shopping-bag, package). */
    $fresh = ['shipping' => 'truck', 'support' => 'headphones', 'secure' => 'bag', 'money_back' => 'package'];
@endphp
<section @class(['sq-features mo-marquee', 'sq-features-icons' => $style === 'icons', 'sq-features-fresh' => $line, 'sq-features-tech' => $style === 'tech', 'sq-features-home' => $style === 'home', 'sq-features-kids' => $style === 'kids', 'sq-features-style' => $style === 'style']) data-marquee='{{ $style === 'tech' ? '{"speed":34,"hold":3000}' : '{"speed":34}' }}' aria-label="{{ __st('souqify.features.label') }}">
    <div class="mo-marquee-lane">
        <ul @class(['flex shrink-0 items-center', 'gap-12 pe-12 max-lg:gap-6 max-lg:pe-6' => $style === 'icons', 'gap-[120px] pe-[120px] max-lg:gap-8 max-lg:pe-8' => $style === 'marquee', 'gap-[52px] pe-[52px]' => $line, 'max-lg:gap-8 max-lg:pe-8' => $line && $style !== 'tech', 'max-lg:gap-0 max-lg:pe-0' => $style === 'tech']) role="list" data-marquee-track>
            @foreach ($items as [$icon, $key])
                <li @class(['flex shrink-0 items-center', 'gap-3 max-lg:gap-1' => $style === 'icons', 'gap-4 max-lg:gap-2' => $style === 'marquee', 'gap-[26px]' => $line, 'max-lg:gap-4' => $line && $style !== 'tech', 'max-lg:gap-2' => $style === 'tech'])>
                    @if ($style === 'icons')
                        <span class="sq-fico sq-fico-{{ $key }}" aria-hidden="true"></span>
                    @elseif ($line)
                        <span class="sq-ico sq-ico-fresh-{{ $fresh[$key] }}" aria-hidden="true"></span>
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
