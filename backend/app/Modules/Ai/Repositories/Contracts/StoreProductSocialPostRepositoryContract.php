<?php

namespace App\Modules\Ai\Repositories\Contracts;

use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Support\Collection;

/**
 * @extends RepositoryContract<StoreProductSocialPost>
 */
interface StoreProductSocialPostRepositoryContract extends RepositoryContract
{
    /**
     * @return Collection<int, StoreProductSocialPost>
     */
    public function allForProduct(int $storeProductId): Collection;

    public function firstOrNew(int $storeProductId, SocialPlatform $platform, string $locale): StoreProductSocialPost;

    public function findForProduct(int $storeProductId, int $id): ?StoreProductSocialPost;
}
