<?php

namespace App\Modules\Platform\Http\Requests\Concerns;

use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\Enums\LogoFont;
use App\Modules\Platform\Enums\LogoShape;
use App\Modules\Platform\Enums\LogoType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Image / text logo choice shared by Appearance › Logo and the setup checklist logo step
 * (old project's LogoRules parity): type, wordmark per language (at least one for a text
 * logo), Arabic + Latin font from LogoFont, text colour, background (hex or transparent)
 * and shape.
 */
trait ValidatesLogoStyle
{
    /**
     * @return array<string, mixed>
     */
    protected function logoStyleRules(): array
    {
        return [
            'logo_type' => ['required', Rule::enum(LogoType::class)],
            'logo_text' => ['nullable', 'array'],
            'logo_text.*' => ['nullable', 'string', 'max:'.LogoSettingsData::MAX_TEXT],
            'logo_font_arabic' => ['required_if:logo_type,text', 'nullable', Rule::in(array_map(static fn (LogoFont $font): string => $font->value, LogoFont::arabic()))],
            'logo_font_latin' => ['required_if:logo_type,text', 'nullable', Rule::in(array_map(static fn (LogoFont $font): string => $font->value, LogoFont::latin()))],
            'logo_color' => ['required_if:logo_type,text', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo_background' => ['required_if:logo_type,text', 'nullable', 'regex:/^(#[0-9a-fA-F]{6}|transparent)$/'],
            'logo_shape' => ['required_if:logo_type,text', 'nullable', Rule::enum(LogoShape::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function logoStyleAttributes(): array
    {
        return [
            'logo_type' => __('platform::logo.fields.type'),
            'logo_text' => __('platform::logo.fields.text'),
            'logo_text.*' => __('platform::logo.fields.text'),
            'logo_font_arabic' => __('platform::logo.fields.font_arabic'),
            'logo_font_latin' => __('platform::logo.fields.font_latin'),
            'logo_color' => __('platform::logo.fields.color'),
            'logo_background' => __('platform::logo.fields.background'),
            'logo_shape' => __('platform::logo.fields.shape'),
        ];
    }

    /**
     * A text logo needs a wordmark in at least one language.
     */
    protected function validateLogoText(Validator $validator): void
    {
        if ($this->input('logo_type') === LogoType::Text->value && LogoSettingsData::cleanText((array) $this->input('logo_text', [])) === []) {
            $validator->errors()->add('logo_text', __('platform::logo.text_required'));
        }
    }

    public function logoType(): LogoType
    {
        return LogoType::tryFrom((string) $this->input('logo_type')) ?? LogoType::Image;
    }

    /**
     * Style to store: the posted text logo, or the current style switched to image.
     */
    public function logoStyle(LogoSettingsData $current): LogoSettingsData
    {
        if ($this->logoType() === LogoType::Image) {
            return $current->withType(LogoType::Image);
        }

        return new LogoSettingsData(
            type: LogoType::Text,
            text: LogoSettingsData::cleanText((array) $this->input('logo_text', [])),
            fontArabic: LogoFont::from((string) $this->input('logo_font_arabic')),
            fontLatin: LogoFont::from((string) $this->input('logo_font_latin')),
            color: strtolower((string) $this->input('logo_color')),
            background: strtolower((string) $this->input('logo_background')),
            shape: LogoShape::from((string) $this->input('logo_shape')),
        );
    }
}
