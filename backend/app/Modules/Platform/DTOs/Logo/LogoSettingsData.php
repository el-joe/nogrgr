<?php

namespace App\Modules\Platform\DTOs\Logo;

use App\Modules\Platform\Enums\LogoFont;
use App\Modules\Platform\Enums\LogoShape;
use App\Modules\Platform\Enums\LogoType;

/**
 * Store logo style (tenant store_settings `logo_style`): image or text logo; a text logo
 * has its wordmark per language, an Arabic font (right-to-left pages) and a Latin font
 * (left-to-right pages), a text colour, a background (hex or transparent) and a shape.
 * Defaults are the old project's (#111827 on #ffffff, rectangle, Cairo / Poppins).
 */
final readonly class LogoSettingsData
{
    public const DEFAULT_COLOR = '#111827';

    public const DEFAULT_BACKGROUND = '#ffffff';

    public const TRANSPARENT = 'transparent';

    public const MAX_TEXT = 60;

    /**
     * @param  array<string, string>  $text  locale => wordmark
     */
    public function __construct(
        public LogoType $type = LogoType::Image,
        public array $text = [],
        public LogoFont $fontArabic = LogoFont::DEFAULT_ARABIC,
        public LogoFont $fontLatin = LogoFont::DEFAULT_LATIN,
        public string $color = self::DEFAULT_COLOR,
        public string $background = self::DEFAULT_BACKGROUND,
        public LogoShape $shape = LogoShape::Rectangle,
    ) {}

    public static function fromSetting(mixed $value): self
    {
        $value = is_array($value) ? $value : [];
        $arabic = LogoFont::tryFrom((string) ($value['font_arabic'] ?? ''));
        $latin = LogoFont::tryFrom((string) ($value['font_latin'] ?? ''));

        return new self(
            type: LogoType::tryFrom((string) ($value['type'] ?? '')) ?? LogoType::Image,
            text: self::cleanText((array) ($value['text'] ?? [])),
            fontArabic: $arabic !== null && $arabic->isArabic() ? $arabic : LogoFont::DEFAULT_ARABIC,
            fontLatin: $latin !== null && ! $latin->isArabic() ? $latin : LogoFont::DEFAULT_LATIN,
            color: self::hex($value['color'] ?? null) ?? self::DEFAULT_COLOR,
            background: ($value['background'] ?? null) === self::TRANSPARENT ? self::TRANSPARENT : (self::hex($value['background'] ?? null) ?? self::DEFAULT_BACKGROUND),
            shape: LogoShape::tryFrom((string) ($value['shape'] ?? '')) ?? LogoShape::Rectangle,
        );
    }

    /**
     * @param  array<array-key, mixed>  $text
     * @return array<string, string>
     */
    public static function cleanText(array $text): array
    {
        $clean = [];

        foreach ($text as $locale => $line) {
            $line = is_string($line) ? trim($line) : '';

            if (is_string($locale) && $line !== '') {
                $clean[$locale] = mb_substr($line, 0, self::MAX_TEXT);
            }
        }

        return $clean;
    }

    public function isText(): bool
    {
        return $this->type === LogoType::Text;
    }

    public function hasText(): bool
    {
        return $this->text !== [];
    }

    /**
     * Wordmark in the locale (English, then any filled language, then the fallback).
     */
    public function textFor(string $locale, string $fallback = ''): string
    {
        return $this->text[$locale] ?? $this->text['en'] ?? (array_values($this->text)[0] ?? $fallback);
    }

    public function fontFor(string $direction): LogoFont
    {
        return $direction === 'rtl' ? $this->fontArabic : $this->fontLatin;
    }

    public function hasBackground(): bool
    {
        return $this->background !== self::TRANSPARENT;
    }

    public function withType(LogoType $type): self
    {
        return new self($type, $this->text, $this->fontArabic, $this->fontLatin, $this->color, $this->background, $this->shape);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSetting(): array
    {
        return [
            'type' => $this->type->value,
            'text' => $this->text,
            'font_arabic' => $this->fontArabic->value,
            'font_latin' => $this->fontLatin->value,
            'color' => $this->color,
            'background' => $this->background,
            'shape' => $this->shape->value,
        ];
    }

    private static function hex(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) === 1 ? strtolower($value) : null;
    }
}
