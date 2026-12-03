<?php

namespace App\Modules\Storefront\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;
use App\Shared\Media\BannerSize;

/**
 * Where a banner shows on the storefront: the home hero slider, the banners beside it (Souqify,
 * up to two; free slots are filled by further hero banners: 1, 2 or 3 slots) or the home promo strip.
 * Labels: engagement::enums.banner_placement (the Storefront module ships no lang, #45).
 */
enum BannerPlacement: string
{
    use HasEnumHelpers;

    case HomeHero = 'home.hero';
    case HomeSide = 'home.side';
    case HomePromo = 'home.promo';

    /**
     * The standard desktop / phone size of this slot, the same in every theme (decision #214).
     */
    public function size(): BannerSize
    {
        return match ($this) {
            self::HomeHero => BannerSize::Hero,
            self::HomeSide => BannerSize::Side,
            self::HomePromo => BannerSize::Promo,
        };
    }

    public static function translationKey(): string
    {
        return 'engagement::enums.banner_placement';
    }
}
