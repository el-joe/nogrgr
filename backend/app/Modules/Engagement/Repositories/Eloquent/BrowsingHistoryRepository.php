<?php

namespace App\Modules\Engagement\Repositories\Eloquent;

use App\Modules\Engagement\Models\BrowsingHistoryEntry;
use App\Modules\Engagement\Repositories\Contracts\BrowsingHistoryRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<BrowsingHistoryEntry>
 */
class BrowsingHistoryRepository extends BaseRepository implements BrowsingHistoryRepositoryContract
{
    protected function model(): string
    {
        return BrowsingHistoryEntry::class;
    }

    public function record(int $customerId, int $storeProductId, int $keep): void
    {
        BrowsingHistoryEntry::query()->updateOrCreate(
            ['customer_id' => $customerId, 'store_product_id' => $storeProductId],
            ['viewed_at' => now()],
        );

        $stale = BrowsingHistoryEntry::query()->where('customer_id', $customerId)
            ->orderByDesc('viewed_at')->orderByDesc('id')->skip($keep)->take(PHP_INT_MAX)->pluck('id');

        if ($stale->isNotEmpty()) {
            BrowsingHistoryEntry::query()->whereKey($stale->all())->delete();
        }
    }

    public function latest(int $customerId, int $limit): Collection
    {
        return BrowsingHistoryEntry::query()->where('customer_id', $customerId)
            ->orderByDesc('viewed_at')->orderByDesc('id')->limit($limit)->get();
    }

    public function remove(int $customerId, int $storeProductId): void
    {
        BrowsingHistoryEntry::query()->where('customer_id', $customerId)->where('store_product_id', $storeProductId)->delete();
    }

    public function clear(int $customerId): void
    {
        BrowsingHistoryEntry::query()->where('customer_id', $customerId)->delete();
    }
}
