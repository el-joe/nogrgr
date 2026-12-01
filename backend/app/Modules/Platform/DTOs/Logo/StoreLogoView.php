<?php

namespace App\Modules\Platform\DTOs\Logo;

use App\Modules\Platform\Enums\LogoFont;

/**
 * What a logo slot renders for the current language: the uploaded image, the styled text
 * wordmark, or (nothing set) the store name in the slot's own theme style.
 */
final readonly class StoreLogoView
{
    public const IMAGE = 'image';

    public const TEXT = 'text';

    public const NAME = 'name';

    public function __construct(
        public string $kind,
        public string $text,
        public ?string $imageUrl = null,
        public ?LogoFont $font = null,
        public ?LogoSettingsData $style = null,
    ) {}

    public function isImage(): bool
    {
        return $this->kind === self::IMAGE;
    }

    public function isText(): bool
    {
        return $this->kind === self::TEXT;
    }

    /**
     * Inline CSS for surfaces without a stylesheet (e-mails).
     */
    public function inlineStyle(int $fontSize = 22): string
    {
        if (! $this->isText() || $this->style === null || $this->font === null) {
            return '';
        }

        $style = 'font-family:'.$this->font->stack().';color:'.$this->style->color.';font-weight:'.$this->font->weight().';font-size:'.$fontSize.'px;line-height:1.2;white-space:nowrap;display:inline-block;';

        if ($this->style->hasBackground()) {
            $style .= 'background-color:'.$this->style->background.';border-radius:'.$this->style->shape->radius().';padding:6px 14px;';
        }

        return $style;
    }
}
