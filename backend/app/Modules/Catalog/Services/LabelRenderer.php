<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Enums\LabelPlaceholder;
use App\Modules\Catalog\Models\ProductLabel;

/**
 * Product labels as the shopper sees them (decision #175): the active labels of a product
 * that apply in the shopping country, text in the locale with its placeholders resolved.
 *
 *   {stock}             units left of the product
 *   {delivery_date}     latest delivery estimate of the country
 *   {free_shipping_min} order weight from which shipping is free in the country
 *
 * A label whose placeholder has no value for this product / country (unlimited stock, no
 * delivery estimate, no free-shipping rule) is left out instead of showing a broken text.
 */
class LabelRenderer
{
    /**
     * @param  iterable<ProductLabel>  $labels  in display order
     * @param  array<string, string|null>  $values  token => value ('{stock}' => '3'); null / missing = unknown
     * @return list<array{id: int, icon: string|null, text: string}>
     */
    public function render(iterable $labels, ?int $countryId, array $values, ?string $locale = null): array
    {
        $rendered = [];

        foreach ($labels as $label) {
            $text = $this->text($label, $countryId, $values, $locale);

            if ($text !== null) {
                $rendered[] = ['id' => (int) $label->id, 'icon' => $label->icon !== null && $label->icon !== '' ? $label->icon : null, 'text' => $text];
            }
        }

        return $rendered;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public function text(ProductLabel $label, ?int $countryId, array $values, ?string $locale = null): ?string
    {
        if (! $label->is_active || ! self::appliesIn($label, $countryId)) {
            return null;
        }

        $text = trim((string) $label->getTranslation('text', $locale ?? app()->getLocale()));

        if ($text === '') {
            return null;
        }

        $replace = [];

        foreach (LabelPlaceholder::cases() as $placeholder) {
            if (! str_contains($text, $placeholder->token())) {
                continue;
            }

            $value = $values[$placeholder->token()] ?? null;

            if ($value === null || $value === '') {
                return null;
            }

            $replace[$placeholder->token()] = $value;
        }

        return strtr($text, $replace);
    }

    /**
     * No country targeting = every country.
     */
    public static function appliesIn(ProductLabel $label, ?int $countryId): bool
    {
        $countries = array_map('intval', $label->country_ids ?? []);

        return $countries === [] || ($countryId !== null && in_array($countryId, $countries, true));
    }
}
