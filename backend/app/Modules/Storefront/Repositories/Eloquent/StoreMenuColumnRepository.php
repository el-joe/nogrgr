<?php

namespace App\Modules\Storefront\Repositories\Eloquent;

use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuColumnRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @extends BaseRepository<StoreMenuColumn>
 */
class StoreMenuColumnRepository extends BaseRepository implements StoreMenuColumnRepositoryContract
{
    protected function model(): string
    {
        return StoreMenuColumn::class;
    }

    public function ordered(): Collection
    {
        return $this->query()->with('links')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function nextSortOrder(): int
    {
        return (int) $this->query()->max('sort_order') + 1;
    }

    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach (array_values($ids) as $index => $id) {
                $this->query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
    }
}
