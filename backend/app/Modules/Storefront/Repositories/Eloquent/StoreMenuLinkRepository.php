<?php

namespace App\Modules\Storefront\Repositories\Eloquent;

use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuLinkRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @extends BaseRepository<StoreMenuLink>
 */
class StoreMenuLinkRepository extends BaseRepository implements StoreMenuLinkRepositoryContract
{
    protected function model(): string
    {
        return StoreMenuLink::class;
    }

    public function forPlacement(MenuLinkPlacement $placement, bool $activeOnly = false): Collection
    {
        return $this->query()
            ->where('placement', $placement->value)
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function nextSortOrder(MenuLinkPlacement $placement, ?int $columnId = null): int
    {
        return (int) $this->query()->where('placement', $placement->value)
            ->when($columnId !== null, fn ($query) => $query->where('column_id', $columnId))
            ->max('sort_order') + 1;
    }

    public function reorder(MenuLinkPlacement $placement, array $ids, ?int $columnId = null): void
    {
        DB::transaction(function () use ($placement, $ids, $columnId): void {
            foreach (array_values($ids) as $index => $id) {
                // Footer links of a column may come from another footer column (drag between columns).
                $this->query()
                    ->whereKey($id)
                    ->when($placement === MenuLinkPlacement::Header, fn ($query) => $query->where('placement', MenuLinkPlacement::Header->value), fn ($query) => $query->where('placement', '!=', MenuLinkPlacement::Header->value))
                    ->update(['sort_order' => $index + 1, 'placement' => $placement->value, 'column_id' => $placement === MenuLinkPlacement::Footer ? $columnId : null]);
            }
        });
    }

    public function forTarget(MenuLinkTarget $type, string $ref): Collection
    {
        return $this->query()->where('target_type', $type->value)->where('target_ref', $ref)->orderBy('id')->get();
    }
}
