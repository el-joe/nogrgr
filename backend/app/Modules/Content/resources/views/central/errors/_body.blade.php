{{--
    Shared error body (Figma 404 127:12974 / 500 127:13129 / 419 127:13167 / 503 127:13205):
    big gradient code or icon disc, title, text and up to two actions.
    Inputs: $code (?string), $icon (?string), $title, $text, $primary [url,label], $secondary [url,label];
    optional (decision #201): $label (small "Error 404" line under an icon disc), $hint (small
    guidance line), $links (list of [url,label] text links under the buttons).
--}}
<section class="relative flex min-h-[420px] flex-col items-center justify-center overflow-hidden px-4 py-16 text-center lg:min-h-[480px] lg:py-[72px]" aria-labelledby="error-title">
    <span class="site-glow site-glow--page" aria-hidden="true"></span>
    @if (! empty($code))
        <p class="site-error-code relative text-[96px] leading-none font-bold tracking-tight lg:text-[160px]" aria-hidden="true">{{ $code }}</p>
    @elseif (! empty($icon))
        <span class="relative grid size-16 place-items-center rounded-full bg-site-tint text-primary lg:size-20" aria-hidden="true"><x-ui::icon :name="$icon" :size="32" @class(['site-spin-slow' => $icon === 'settings']) /></span>
    @endif
    @if (! empty($label))
        <p class="relative mt-4 rounded-full bg-site-tint px-3 py-1 text-xs font-medium text-primary" data-error-code="{{ $label }}">{{ __('content::site.errors.error_code', ['code' => $label]) }}</p>
    @endif
    <h1 id="error-title" class="relative mt-4 text-2xl font-bold text-site-ink lg:mt-6 lg:text-[32px]" data-reveal="fade-up">{{ $title }}</h1>
    <p class="relative mt-3 max-w-md text-sm text-site-gray lg:text-base [overflow-wrap:anywhere]" data-reveal="fade-up" data-reveal-delay="80">{{ $text }}</p>
    @if (! empty($hint))
        <p class="relative mt-2 max-w-md text-xs text-site-gray lg:text-sm" data-reveal="fade-up" data-reveal-delay="120">{{ $hint }}</p>
    @endif
    <div class="relative mt-6 flex flex-wrap justify-center gap-2" data-reveal="fade-up" data-reveal-delay="160">
        @if (! empty($primary))
            <a href="{{ $primary[0] }}" class="site-btn inline-flex h-10 items-center justify-center rounded-lg bg-primary px-6 text-sm font-medium text-white hover:bg-primary-hover">{{ $primary[1] }}</a>
        @endif
        @if (! empty($secondary))
            <a href="{{ $secondary[0] }}" class="site-btn inline-flex h-10 items-center justify-center rounded-lg border border-primary bg-white px-6 text-sm font-medium text-primary hover:bg-site-tint">{{ $secondary[1] }}</a>
        @endif
    </div>
    @if (! empty($links))
        <ul class="relative mt-5 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm" data-reveal="fade-up" data-reveal-delay="200">
            @foreach ($links as [$linkUrl, $linkLabel])
                <li><a href="{{ $linkUrl }}" class="site-link font-medium text-primary underline-offset-4 hover:underline">{{ $linkLabel }}</a></li>
            @endforeach
        </ul>
    @endif
</section>
