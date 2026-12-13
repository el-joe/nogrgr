<?php

namespace App\Modules\Storefront\Repositories\Contracts;

use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Store footer columns (tenant DB, Store design › Menus).
 *
 * @extends RepositoryContract<StoreMenuColumn>
 */
interface StoreMenuColumnRepositoryContract extends RepositoryContract
{
    /**
     * @return Collection<int, StoreMenuColumn> in sort order, links eager loaded
     */
    public function ordered(): Collection;

    public function nextSortOrder(): int;

    /**
     * @param  list<int>  $ids  new column order
     */
    public function reorder(array $ids): void;
}
