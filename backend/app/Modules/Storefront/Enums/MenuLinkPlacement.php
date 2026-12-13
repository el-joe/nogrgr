<?php

namespace App\Modules\Storefront\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Where a store menu link shows (Store design › Menus): the header nav (store bar above
 * every theme header), a footer link column (StoreMenuColumn) or the footer bottom bar.
 */
enum MenuLinkPlacement: string
{
    use HasEnumHelpers;

    case Header = 'header';
    case Footer = 'footer';
    case Legal = 'legal';

    /** Footer placements (a column or the bottom bar). */
    public function inFooter(): bool
    {
        return $this !== self::Header;
    }

    /**
     * Labels live in the Content module's panel translations: the Storefront module ships no
     * lang directory (decision #45, StorefrontStaticTextsTest).
     */
    public static function translationKey(): string
    {
        return 'content::store_enums.menu_link_placement';
    }
}
