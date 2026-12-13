<?php

namespace App\Modules\Storefront\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * What a store menu link points at (Store design › Menus). `target_ref` holds the store
 * page id, the category ref key ("central:5" / "store:3", StoreCategoryRef), the store
 * product id or the BuiltinStoreLink value; custom links keep their own `url`.
 */
enum MenuLinkTarget: string
{
    use HasEnumHelpers;

    case Page = 'page';
    case Category = 'category';
    case Product = 'product';
    case Builtin = 'builtin';
    case Custom = 'custom';

    /** The link may leave its label empty and show the target's own name (page title, category name). */
    public function labelOptional(): bool
    {
        return in_array($this, [self::Page, self::Category, self::Builtin], true);
    }

    public static function translationKey(): string
    {
        return 'content::store_enums.menu_link_target';
    }
}
