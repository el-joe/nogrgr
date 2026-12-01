{{--
    "Ready to turn some of your products into a genuine brand?" (Dashboard 12:11267 section 7,
    #151515 r24 1156 × 409): copy, the two distribution options (Exclusive to your store /
    Available through the merchant network), "Start building your Brand" → brand request
    form (requests.brand.create; hidden without its permission) and the 3-step parcel art
    (Figma 12:11842). The chosen option travels to the form as ?audience=.
--}}
@php
    $brandUrl = \App\Modules\Platform\Services\OnboardingService::accessibleVendorUrl('requests.brand.create');
@endphp
@if ($brandUrl)
    <section class="vnd-promo grid items-center gap-6 rounded-[24px] p-4 sm:p-6 lg:grid-cols-[minmax(0,778px)_minmax(0,330px)] lg:justify-between" aria-labelledby="brand-title" data-reveal="fade-up" data-brand-card>
        <div class="grid min-w-0 gap-4">
            <div class="grid gap-2">
                <h2 id="brand-title" class="text-2xl font-bold leading-[1.4] sm:text-[32px]">{{ __('platform::dashboard_home.brand.title') }}</h2>
                <p class="max-w-[778px] text-sm leading-[1.6] text-[#e5e5e5]">{{ __('platform::dashboard_home.brand.body') }}</p>
            </div>
            <p class="text-lg font-medium text-primary sm:text-xl">{{ __('platform::dashboard_home.brand.pick') }}</p>
            <div class="flex flex-wrap gap-4 sm:gap-6" role="radiogroup" aria-labelledby="brand-title">
                <button type="button" class="vnd-promo-option" role="radio" aria-checked="true" aria-pressed="true" data-brand-option="exclusive"><x-ui::icon name="lock" :size="24" />{{ __('platform::dashboard_home.brand.exclusive') }}</button>
                <button type="button" class="vnd-promo-option" role="radio" aria-checked="false" aria-pressed="false" data-brand-option="network"><x-ui::icon name="globe" :size="24" />{{ __('platform::dashboard_home.brand.network') }}</button>
            </div>
            <a href="{{ $brandUrl }}?audience=exclusive" data-brand-cta data-base="{{ $brandUrl }}" class="vnd-cta vnd-cta-primary w-full rounded-[12px] lg:max-w-[618px]">{{ __('platform::dashboard_home.brand.cta') }}<x-ui::icon name="arrow-right" :size="22" data-flip /></a>
        </div>
        <div class="relative mx-auto grid h-[306px] w-full max-w-[330px] place-items-center max-lg:order-first" role="img" aria-label="{{ __('platform::dashboard_home.brand.art') }}">
            <span class="vnd-brand-art" aria-hidden="true"></span>
            <ol class="pointer-events-none absolute inset-0" aria-hidden="true">
                @foreach (['1' => 'top-[31px] end-[24px]', '2' => 'top-[175px] start-[-12px]', '3' => 'bottom-[-6px] end-[-8px]'] as $step => $position)
                    <li class="vnd-promo-step absolute {{ $position }}"><span class="font-semibold text-primary">{{ $step }}.</span>{{ __('platform::dashboard_home.brand.steps.'.$step) }}</li>
                @endforeach
            </ol>
        </div>
    </section>
@endif
