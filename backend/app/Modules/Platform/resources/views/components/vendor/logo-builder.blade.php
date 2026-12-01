{{--
    Logo builder (old project's logo builder parity): image or text logo. The image panel
    is the slot (each page brings its own upload field); the text panel has the wordmark
    per language, an Arabic + an English font (Select2, each option shown in its font), the
    text colour, the background (colour or transparent), the shape, and a live preview on a
    light and a dark header. Shared by Appearance › Logo and the setup checklist logo modal;
    behaviour in resources/js/panels/vendor/logo-builder.js (fonts load on demand).
    <x-vendor::logo-builder :style="$logoStyle" :locales="$locales" :store-name="$name" id="appearance-logo">…image fields…</x-vendor::logo-builder>
--}}
@props(['style', 'locales' => null, 'storeName' => '', 'id' => 'logo-builder'])
@php
    /** @var \App\Modules\Platform\DTOs\Logo\LogoSettingsData $style */
    $locales ??= \App\Shared\Support\Locale::enabled();
    $type = \App\Shared\Support\Ui::old('logo_type', $style->type->value);
    $fontGroups = ['arabic' => \App\Modules\Platform\Enums\LogoFont::arabic(), 'latin' => \App\Modules\Platform\Enums\LogoFont::latin()];
    $fontSelected = ['arabic' => $style->fontArabic->value, 'latin' => $style->fontLatin->value];
    $transparent = $style->background === \App\Modules\Platform\DTOs\Logo\LogoSettingsData::TRANSPARENT;
    $background = $transparent ? \App\Modules\Platform\DTOs\Logo\LogoSettingsData::DEFAULT_BACKGROUND : $style->background;
@endphp
<div data-logo-builder data-store-name="{{ $storeName }}" {{ $attributes->class(['grid gap-5']) }}>
    <fieldset class="grid gap-2" data-field>
        <legend class="mb-2 text-sm font-medium text-ink">{{ __('platform::logo.type') }}</legend>
        <div class="inline-flex w-full rounded-control bg-subtle p-1 sm:w-auto sm:justify-self-start" role="radiogroup">
            @foreach (\App\Modules\Platform\Enums\LogoType::cases() as $case)
                <label class="flex-1 cursor-pointer sm:flex-none">
                    <input type="radio" name="logo_type" value="{{ $case->value }}" class="peer sr-only" data-logo-type @checked($type === $case->value)>
                    <span class="flex h-9 items-center justify-center gap-2 rounded-[8px] px-4 text-[13px] font-medium text-ink-secondary transition peer-checked:bg-surface peer-checked:text-ink peer-checked:shadow-card peer-focus-visible:ring-2 peer-focus-visible:ring-primary">
                        <x-ui::icon :name="$case === \App\Modules\Platform\Enums\LogoType::Image ? 'image' : 'edit'" :size="16" />
                        {{ __('platform::logo.types.'.$case->value) }}
                    </span>
                </label>
            @endforeach
        </div>
        <p data-error-for="logo_type" class="ui-error text-xs text-danger" role="alert" hidden></p>
    </fieldset>

    <div class="grid gap-5" data-logo-panel="image" @if ($type !== 'image') hidden @endif>
        {{ $slot }}
    </div>

    <div class="grid gap-5" data-logo-panel="text" @if ($type !== 'text') hidden @endif>
        <div class="grid gap-2">
            <x-ui::locale-tabs :id="$id.'-text'" :locales="$locales">
                @foreach ($locales as $code => $language)
                    <x-ui::locale-pane :parent="$id.'-text'" :locale="$code" :active="array_key_first($locales)">
                        <x-ui::input :name="'logo_text['.$code.']'" :id="$id.'-text-'.$code" :label="__('platform::logo.text').' · '.($language['native'] ?? $language['name'] ?? $code)" :value="$style->text[$code] ?? ''" maxlength="{{ \App\Modules\Platform\DTOs\Logo\LogoSettingsData::MAX_TEXT }}" dir="{{ $language['dir'] ?? 'ltr' }}" data-logo-text="{{ $code }}" data-logo-dir="{{ $language['dir'] ?? 'ltr' }}" :placeholder="$storeName" />
                    </x-ui::locale-pane>
                @endforeach
            </x-ui::locale-tabs>
            <p class="text-xs text-ink-muted">{{ __('platform::logo.text_help') }}</p>
            <p data-error-for="logo_text" class="ui-error text-xs text-danger" role="alert" hidden></p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($fontGroups as $group => $fonts)
                <x-ui::field :label="__('platform::logo.font_'.$group)" :for="$id.'-font-'.$group" :helper="__('platform::logo.font_'.$group.'_help')" error-key="logo_font_{{ $group }}">
                    <select id="{{ $id }}-font-{{ $group }}" name="logo_font_{{ $group }}" data-select data-font-preview class="ui-control" data-logo-font="{{ $group === 'arabic' ? 'rtl' : 'ltr' }}" aria-describedby="{{ $id }}-font-{{ $group }}-helper {{ $id }}-font-{{ $group }}-error">
                        @foreach ($fonts as $font)
                            <option value="{{ $font->value }}" data-font-family="{{ $font->stack() }}" data-font-weight="{{ $font->weight() }}" @selected($fontSelected[$group] === $font->value)>{{ $font->label() }}</option>
                        @endforeach
                    </select>
                </x-ui::field>
            @endforeach
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="grid content-start gap-1.5">
                <label for="{{ $id }}-color" class="text-[13px] font-medium text-ink">{{ __('platform::logo.color') }}</label>
                <span class="flex items-center gap-2">
                    <input type="color" id="{{ $id }}-color" name="logo_color" value="{{ $style->color }}" class="h-10 w-14 cursor-pointer rounded-control border border-line bg-field p-1" data-logo-color>
                    <span class="text-sm text-ink-secondary" dir="ltr" data-logo-color-hex>{{ $style->color }}</span>
                </span>
                <p data-error-for="logo_color" class="ui-error text-xs text-danger" role="alert" hidden></p>
            </div>
            <div class="grid content-start gap-1.5">
                <label for="{{ $id }}-background" class="text-[13px] font-medium text-ink">{{ __('platform::logo.background') }}</label>
                <input type="hidden" name="logo_background" value="{{ $style->background }}" data-logo-background-value>
                <span class="flex items-center gap-2">
                    <input type="color" id="{{ $id }}-background" value="{{ $background }}" class="h-10 w-14 cursor-pointer rounded-control border border-line bg-field p-1 disabled:cursor-not-allowed disabled:opacity-40" data-logo-background @disabled($transparent)>
                    <span class="text-sm text-ink-secondary" dir="ltr" data-logo-background-hex>{{ $transparent ? '' : $background }}</span>
                </span>
                <x-ui::checkbox :name="$id.'-transparent'" :label="__('platform::logo.transparent')" :checked="$transparent" data-logo-transparent />
                <p data-error-for="logo_background" class="ui-error text-xs text-danger" role="alert" hidden></p>
            </div>
            <x-ui::radio-group name="logo_shape" :label="__('platform::logo.shape')" :options="collect(\App\Modules\Platform\Enums\LogoShape::cases())->mapWithKeys(fn ($shape) => [$shape->value => __('platform::logo.shapes.'.$shape->value)])->all()" :value="$style->shape->value" :inline="false" data-logo-shape />
        </div>

        <div class="grid gap-2">
            <p class="text-[13px] font-medium text-ink">{{ __('platform::logo.preview') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['light', 'dark'] as $surface)
                    <div @class(['ui-logo-stage flex h-28 min-w-0 flex-col items-center justify-center gap-2 overflow-hidden rounded-control border border-line px-4', 'ui-logo-stage-light' => $surface === 'light', 'ui-logo-stage-dark' => $surface === 'dark'])>
                        @foreach (collect($locales)->unique('dir') as $code => $language)
                            <span class="ui-logo-text" dir="{{ $language['dir'] ?? 'ltr' }}" data-logo-sample="{{ $language['dir'] ?? 'ltr' }}">{{ $style->text[$code] ?? ($style->textFor($code, $storeName)) }}</span>
                        @endforeach
                        <span class="sr-only">{{ __('platform::logo.preview_'.$surface) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
