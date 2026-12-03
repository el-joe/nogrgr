<?php

namespace App\Modules\Ai\Repositories\Eloquent;

use App\Modules\Ai\Enums\VideoAdStatus;
use App\Modules\Ai\Models\VideoAd;
use App\Modules\Ai\Repositories\Contracts\VideoAdRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<VideoAd>
 */
class VideoAdRepository extends BaseRepository implements VideoAdRepositoryContract
{
    protected function model(): string
    {
        return VideoAd::class;
    }

    public function activeCount(): int
    {
        return $this->query()
            ->whereIn('status', array_map(static fn (VideoAdStatus $status): string => $status->value, VideoAdStatus::active()))
            ->where('created_at', '>=', now()->subHours(2))
            ->count();
    }

    public function latestReady(int $limit, ?int $countryId = null): Collection
    {
        return $this->query()
            ->where('status', VideoAdStatus::Ready->value)
            ->when($countryId !== null, static fn (Builder $query) => $query->where(static fn (Builder $where) => $where->where('country_id', $countryId)->orWhereNull('country_id')))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function history(?int $productId, int $limit): Collection
    {
        return $this->query()
            ->when($productId !== null, static fn (Builder $query) => $query->where('store_product_id', $productId))
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function historyCount(?int $productId): int
    {
        return $this->query()->when($productId !== null, static fn (Builder $query) => $query->where('store_product_id', $productId))->count();
    }

    public function activeFor(int $productId): ?VideoAd
    {
        /** @var VideoAd|null */
        return $this->query()
            ->where('store_product_id', $productId)
            ->whereIn('status', array_map(static fn (VideoAdStatus $status): string => $status->value, VideoAdStatus::active()))
            ->where('created_at', '>=', now()->subHours(2))
            ->latest('id')
            ->first();
    }

    public function versions(int $rootId): Collection
    {
        return $this->query()
            ->where(static fn (Builder $query) => $query->where('id', $rootId)->orWhere('parent_id', $rootId))
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get();
    }

    public function nextVersion(int $rootId): int
    {
        return (int) $this->query()->where(static fn (Builder $query) => $query->where('id', $rootId)->orWhere('parent_id', $rootId))->max('version') + 1;
    }

    public function listing(): Builder
    {
        return $this->query()->select('video_ads.*');
    }
}
