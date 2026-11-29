{{--
    Elora Breeze trust strip (Figma 1:28069, phone m 1:25871): accent bar 84 tall (phone 39), four
    items — white icon + title — separated by white 2px rules. Centred and static when the items fit,
    an infinite draggable marquee when they do not (phones / tablets; core/motion/marquee.js, pauses on
    hover / touch / focus, static with reduced motion). Icons: local Figma exports (images/elora/icons/breeze).
--}}
@php($items = [['truck', 'shipping'], ['headphones', 'support'], ['package', 'money_back'], ['bag', 'secure']])
<section class="brz-features mo-marquee" data-marquee='{"speed":40}' data-reveal="fade" aria-label="{{ __st('elora.features.label') }}">
    <div class="mo-marquee-lane">
        <ul class="brz-features-track" role="list" data-marquee-track>
            @foreach ($items as [$icon, $key])
                <li class="brz-feature">
                    <span class="brz-ico brz-ico-feature-{{ $icon }}" aria-hidden="true"></span>
                    <span class="brz-feature-title">{{ __st('elora.features.'.$key.'.title') }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
