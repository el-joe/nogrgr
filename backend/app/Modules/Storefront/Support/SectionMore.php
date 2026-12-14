<?php

namespace App\Modules\Storefront\Support;

use Illuminate\Support\Facades\Route;

/**
 * "See all" URL of a home product section (decision #227): the listing that shows the section's
 * own products. A page-builder source sets `more_url` (HomeSectionHydrator); otherwise the theme
 * rail's data key decides. Sections whose design draws no "see all" (no `more`) get null.
 */
final class SectionMore
{
    /** Theme rail data key => [route name, query]. */
    private const DATA = [
        'trending' => ['storefront.trending', []],
        'featured' => ['storefront.featured', []],
        'recommended' => ['storefront.recommended', []],
        'best' => ['storefront.best-sellers', []],
        'newRail' => ['storefront.new-in', []],
        'topRated' => ['storefront.top-rated', []],
        'offers' => ['storefront.offers', []],
        'deals' => ['storefront.offers', ['flash' => 1]],
    ];

    /**
     * @param  array<string, mixed>  $section
     */
    public static function url(array $section): ?string
    {
        if (empty($section['more'])) {
            return null;
        }

        if (array_key_exists('more_url', $section)) {
            return is_string($section['more_url']) ? $section['more_url'] : null;
        }

        [$name, $query] = self::DATA[is_string($section['data'] ?? null) ? $section['data'] : ''] ?? [(string) $section['more'], []];

        return Route::has($name) ? route($name, $query) : null;
    }
}
