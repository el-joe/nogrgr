<?php

namespace App\Modules\Engagement\Repositories\Contracts;

use App\Modules\Engagement\Models\BrowsingHistoryEntry;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Customer browsing history (tenant DB).
 *
 * @extends RepositoryContract<BrowsingHistoryEntry>
 */
interface BrowsingHistoryRepositoryContract extends RepositoryContract
{
    /**
     * Stamps the product as just viewed and keeps only the newest $keep entries.
     */
    public function record(int $customerId, int $storeProductId, int $keep): void;

    /**
     * @return Collection<int, BrowsingHistoryEntry> newest first
     */
    public function latest(int $customerId, int $limit): Collection;

    public function remove(int $customerId, int $storeProductId): void;

    public function clear(int $customerId): void;
}
