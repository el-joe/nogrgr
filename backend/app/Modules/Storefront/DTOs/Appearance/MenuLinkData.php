<?php

namespace App\Modules\Storefront\DTOs\Appearance;

use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;

/**
 * Store menu link input (Store design › Menus): header nav, a footer column ($columnId)
 * or the footer bottom bar; target = page id / category ref / product id / built-in key,
 * or the custom $url. An empty $label shows the target's own name.
 */
final readonly class MenuLinkData
{
    /**
     * @param  array<string, string>  $label  locale => text
     */
    public function __construct(
        public MenuLinkPlacement $placement,
        public array $label,
        public MenuLinkTarget $targetType = MenuLinkTarget::Custom,
        public ?string $targetRef = null,
        public ?string $url = null,
        public ?int $columnId = null,
        public bool $isActive = true,
    ) {}
}
