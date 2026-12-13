<?php

namespace App\Modules\Storefront\Repositories\Contracts;

use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Store menu links (tenant DB, Store design › Menus).
 *
 * @extends RepositoryContract<StoreMenuLink>
 */
interface StoreMenuLinkRepositoryContract extends RepositoryContract
{
    /**
     * @return Collection<int, StoreMenuLink> in sort order
     */
    public function forPlacement(MenuLinkPlacement $placement, bool $activeOnly = false): Collection;

    public function nextSortOrder(MenuLinkPlacement $placement, ?int $columnId = null): int;

    /**
     * New order of a header list, a footer column ($columnId) or the bottom bar; footer
     * links dropped in from another column / the bar move there.
     *
     * @param  list<int>  $ids
     */
    public function reorder(MenuLinkPlacement $placement, array $ids, ?int $columnId = null): void;

    /**
     * @return Collection<int, StoreMenuLink>
     */
    public function forTarget(MenuLinkTarget $type, string $ref): Collection;
}
