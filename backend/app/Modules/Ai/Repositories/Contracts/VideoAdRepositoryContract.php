<?php

namespace App\Modules\Ai\Repositories\Contracts;

use App\Modules\Ai\Models\VideoAd;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Video ads of the AI Advertising Studio (tenant DB, current store).
 *
 * @extends RepositoryContract<VideoAd>
 */
interface VideoAdRepositoryContract extends RepositoryContract
{
    /**
     * Ads still being generated (count toward the monthly quota before their usage row exists).
     */
    public function activeCount(): int;

    /**
     * Newest ready ads, optionally of one target country.
     *
     * @return Collection<int, VideoAd>
     */
    public function latestReady(int $limit, ?int $countryId = null): Collection;

    /**
     * Listing of the Advertising Library (DataTable).
     *
     * @return Builder<VideoAd>
     */
    public function listing(): Builder;

    /**
     * Newest ads of a product (all products when null) for the "My ads" tab.
     *
     * @return Collection<int, VideoAd>
     */
    public function history(?int $productId, int $limit): Collection;

    public function historyCount(?int $productId): int;

    /** The product's ad still being generated (re-opening the studio shows its progress). */
    public function activeFor(int $productId): ?VideoAd;

    /**
     * The ad chain of a root ad (itself + re-renders + size exports), newest version first.
     *
     * @return Collection<int, VideoAd>
     */
    public function versions(int $rootId): Collection;

    public function nextVersion(int $rootId): int;
}
