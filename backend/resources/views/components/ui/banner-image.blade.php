{{--
    Standard banner image field (decision #214): one desktop OR phone image of a banner slot.
    Prints the required size ("Minimum 1440 × 540 px, ratio 8:3"), a small preview frame in the
    slot's shape and checks the picked file in the browser before upload (panels/ui/banner-image.js);
    the FormRequest checks it again (App\Shared\Media\Rules\BannerImageSize).
      name      file field base name (image / mobile_image / banner / mobile_banner): posts
                <name>[] and, for a kept image, <name>_keep[]
      device    desktop | phone
      kind      BannerSize value (hero / side / promo / flash_sale)
      slotFrom  name of the form's placement <select>; slotMap = placement value => slot
      url       current image (edit); size = [width, height] of it; legacy = its "Re-upload at …" note
--}}
@props(['name', 'device' => 'desktop', 'kind' => 'hero', 'slotFrom' => null, 'slotMap' => [], 'label' => null, 'url' => null, 'size' => null, 'legacy' => null, 'required' => false, 'id' => null])
@php
    $id ??= \App\Shared\Support\Ui::id($name.'-'.$device);
    $error = \App\Shared\Support\Ui::error($name, $errors ?? null) ?? \App\Shared\Support\Ui::error($name.'.0', $errors ?? null);
    $standard = \App\Shared\Media\BannerSize::tryFrom((string) $kind) ?? \App\Shared\Media\BannerSize::Hero;
    [$minWidth, $minHeight] = $standard->for($device);
    $ratio = $standard->ratioLabel($device);
    $label ??= __('ui.banner_image.'.$device);
@endphp
<x-ui::field :label="$label" :for="$id" :required="$required" :error="$error" :error-key="$name" {{ $attributes->only('class') }}>
    <div
        data-banner-image
        data-banner-device="{{ $device }}"
        data-banner-slot="{{ $standard->value }}"
        data-banner-sizes='@json(\App\Shared\Media\BannerSize::table())'
        @if ($slotFrom) data-banner-slot-from="{{ $slotFrom }}" data-banner-slot-map='@json($slotMap)' @endif
        data-hint-template="{{ __('ui.banner_image.hint', ['width' => ':width', 'height' => ':height', 'ratio' => ':ratio']) }}"
        data-msg-shape="{{ __('ui.banner_image.wrong_shape', ['ratio' => ':ratio', 'width' => ':width', 'height' => ':height', 'double_width' => ':double_width', 'double_height' => ':double_height', 'actual_width' => ':actual_width', 'actual_height' => ':actual_height']) }}"
        data-msg-small="{{ __('ui.banner_image.too_small', ['width' => ':width', 'height' => ':height', 'actual_width' => ':actual_width', 'actual_height' => ':actual_height']) }}"
        data-msg-unreadable="{{ __('ui.banner_image.unreadable') }}"
        class="flex flex-wrap items-start gap-4"
    >
        <div class="relative w-44 shrink-0 overflow-hidden rounded-control border border-dashed border-line-strong bg-subtle" style="aspect-ratio: {{ $minWidth }} / {{ $minHeight }}" data-banner-frame>
            <img src="{{ $url ?? '' }}" alt="" class="ui-checker size-full object-contain" data-banner-preview @if (! $url) hidden @endif>
            <span class="absolute inset-0 grid place-items-center text-xs font-medium text-ink-secondary" data-banner-empty @if ($url) hidden @endif><span data-banner-ratio>{{ $ratio }}</span></span>
        </div>
        <div class="grid min-w-0 flex-1 gap-1.5">
            <p class="text-sm font-medium text-ink" data-banner-hint>{{ __('ui.banner_image.hint', ['width' => $minWidth, 'height' => $minHeight, 'ratio' => $ratio]) }}</p>
            <p class="text-xs text-ink-secondary" dir="ltr" data-banner-size>{{ $size ? $size[0].' × '.$size[1] : '' }}</p>
            @if ($legacy)
                <p class="text-xs font-medium text-warning" data-banner-legacy>{{ $legacy }}</p>
            @endif
            <label for="{{ $id }}" class="inline-flex w-fit cursor-pointer items-center gap-2 rounded-control border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink-brand transition-colors hover:border-primary hover:bg-primary-subtle focus-within:ring-2 focus-within:ring-primary">
                <x-ui::icon name="image" :size="16" />
                {{ $url ? __('ui.banner_image.replace') : __('ui.banner_image.choose') }}
                <input type="file" id="{{ $id }}" name="{{ $name }}[]" accept="image/png,image/jpeg,image/webp,image/avif" class="sr-only" @if ($error) aria-invalid="true" @endif aria-describedby="{{ $id }}-error">
            </label>
            @if ($url)
                <input type="hidden" name="{{ $name }}_keep[]" value="{{ $name }}">
            @endif
        </div>
    </div>
</x-ui::field>
