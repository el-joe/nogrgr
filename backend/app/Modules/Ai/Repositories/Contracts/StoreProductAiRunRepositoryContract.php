<?php

namespace App\Modules\Ai\Repositories\Contracts;

use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Models\StoreProductAiRun;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @extends RepositoryContract<StoreProductAiRun>
 */
interface StoreProductAiRunRepositoryContract extends RepositoryContract
{
    /**
     * Runs of one product and kind, newest first.
     *
     * @return Collection<int, StoreProductAiRun>
     */
    public function forProduct(int $storeProductId, AiRunKind $kind, int $limit = 50): Collection;

    public function countForProduct(int $storeProductId, AiRunKind $kind): int;

    public function findForProduct(int $storeProductId, AiRunKind $kind, int $id): ?StoreProductAiRun;

    public function latestForProduct(int $storeProductId, AiRunKind $kind): ?StoreProductAiRun;

    /**
     * Deletes the runs of a kind created before the cut-off (whole store); returns how many.
     */
    public function pruneBefore(AiRunKind $kind, Carbon $before): int;
}
