<?php

namespace App\Modules\Storefront\Support;

/**
 * Vite entries of a storefront page (decision #191). Elora and Souqify ship one stylesheet
 * per theme variant (resources/css/storefront/bundles/{family}-{variant}.css: the shared
 * family layers + only that variant's pixel layer, same cascade order as the union file),
 * so a store downloads one variant instead of six. Pages without a store variant (admin
 * storefront galleries) and Ecommet use the family union entry.
 */
final class StorefrontAssets
{
    /** Variants that have their own bundle, per family. */
    private const BUNDLED = [
        'elora' => ['1', '2', '3', '4', '5', '6'],
        'souqify' => ['1', '2', '3', '4', '5', '6'],
    ];

    public static function stylesheet(string $family, int|string|null $variant): string
    {
        $variant = $variant === null ? null : (string) $variant;

        if ($variant !== null && in_array($variant, self::BUNDLED[$family] ?? [], true)) {
            return 'resources/css/storefront/bundles/'.$family.'-'.$variant.'.css';
        }

        return 'resources/css/storefront-'.$family.'.css';
    }

    public static function script(string $family): string
    {
        return 'resources/js/storefront-'.$family.'.js';
    }

    /**
     * @return list<string>
     */
    public static function entries(string $family, int|string|null $variant): array
    {
        return [self::stylesheet($family, $variant), self::script($family)];
    }
}
