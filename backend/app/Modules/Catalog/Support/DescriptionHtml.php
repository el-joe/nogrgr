<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Notifications\Support\EmailHtmlSanitizer;

/**
 * Product description HTML (rich-text editor, imports, AI translations): sanitised for
 * printing, sanitised from a form, and as plain text for previews.
 */
final class DescriptionHtml
{
    /**
     * Safe to print unescaped; an old plain-text description keeps its line breaks.
     */
    public static function render(?string $value): string
    {
        $value = trim((string) $value);

        if ($value !== '' && preg_match('#</?[a-z][^>]*>#i', $value) !== 1) {
            return '<p>'.preg_replace('/\R/u', '<br>', e($value, false)).'</p>';
        }

        return EmailHtmlSanitizer::clean($value);
    }

    /**
     * Posted value: sanitised, null when the editor is empty ("<p><br></p>"). Anything
     * that is not a string is left for the validation rules.
     */
    public static function fromInput(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $html = EmailHtmlSanitizer::clean($value);

        return self::plain($html) === '' && preg_match('/<(img|table|hr)\b/', $html) !== 1 ? null : $html;
    }

    public static function plain(?string $value): string
    {
        // Line breaks of the source are not breaks in HTML; only the tags are.
        $html = (string) preg_replace('/\s+/u', ' ', self::render($value));
        $text = html_entity_decode(strip_tags((string) preg_replace('#<(br|/p|/li|/h[1-6]|/div|/tr|/td|/th)\b[^>]*>#i', "$0\n", $html)), ENT_QUOTES | ENT_HTML5);

        return (string) preg_replace(['/[^\S\n]*\n\s*/u', '/^\s+|\s+$/u'], ["\n", ''], $text);
    }
}
