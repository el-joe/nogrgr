{{--
    Elora Noir trust strip (Figma 1:26991, phone m 1:24535): navy bar, icon + title + subtitle,
    infinite draggable marquee on desktop (core/motion/marquee.js); on phones one item at a
    time rotates in place (CSS keyframes, paused on hover / touch, static with reduced motion).
    Texts are the store static texts (elora.features.*).
--}}
@php($items = [['truck', 'shipping'], ['headphones', 'support'], ['secure-bag', 'secure'], ['package', 'money_back']])
<section class="noir-features" data-reveal="fade" aria-label="{{ __st('elora.features.label') }}">
    <div class="mo-marquee max-lg:hidden" data-marquee='{"speed":40}'>
        <div class="mo-marquee-lane">
            <ul class="noir-features-track" role="list" data-marquee-track>
                @foreach ($items as [$icon, $key])
                    <li class="noir-feature">
                        <span class="nz-ico nz-ico-feature-{{ $icon }}" aria-hidden="true"></span>
                        <span class="grid">
                            <span class="noir-feature-title">{{ __st('elora.features.'.$key.'.title') }}</span>
                            <span class="noir-feature-body">{{ __st('elora.features.'.$key.'.body') }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
    <ul class="noir-features-rotor lg:hidden" role="list">
        @foreach ($items as $index => [$icon, $key])
            <li class="noir-feature-m" style="--i: {{ $index }}">
                <span class="nz-ico nz-ico-feature-truck-m" aria-hidden="true"></span>
                <span>{{ __st('elora.features.'.$key.'.title') }}</span>
            </li>
        @endforeach
    </ul>
</section>
