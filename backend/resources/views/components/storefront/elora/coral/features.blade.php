{{--
    Elora Coral trust strip (Figma 1:27477, phone m 1:25272): solid accent bar, 88 tall (phone 63),
    each item = a white icon over its title, centred. Infinite draggable marquee on every width
    (core/motion/marquee.js: pauses on hover / touch / focus, static with reduced motion). The
    icons are the local Figma exports (images/elora/icons/noir). Texts: store static texts.
--}}
@php($items = [['truck', 'shipping'], ['headphones', 'support'], ['package', 'money_back'], ['secure-bag', 'secure']])
<section class="coral-features mo-marquee" data-marquee='{"speed":40}' data-reveal="fade" aria-label="{{ __st('elora.features.label') }}">
    <div class="mo-marquee-lane">
        <ul class="coral-features-track" role="list" data-marquee-track>
            @foreach ($items as [$icon, $key])
                <li class="coral-feature">
                    <span class="nz-ico nz-ico-feature-{{ $icon }}" aria-hidden="true"></span>
                    <span class="coral-feature-title">{{ __st('elora.features.'.$key.'.title') }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
