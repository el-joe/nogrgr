<?php

namespace App\Modules\Ai\Repositories\Eloquent;

use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Models\StoreProductSocialPost;
use App\Modules\Ai\Repositories\Contracts\StoreProductSocialPostRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<StoreProductSocialPost>
 */
class StoreProductSocialPostRepository extends BaseRepository implements StoreProductSocialPostRepositoryContract
{
    protected function model(): string
    {
        return StoreProductSocialPost::class;
    }

    public function allForProduct(int $storeProductId): Collection
    {
        return $this->query()->where('store_product_id', $storeProductId)->orderBy('platform')->orderBy('locale')->get();
    }

    public function firstOrNew(int $storeProductId, SocialPlatform $platform, string $locale): StoreProductSocialPost
    {
        return $this->query()->firstOrNew(['store_product_id' => $storeProductId, 'platform' => $platform->value, 'locale' => $locale]);
    }

    public function findForProduct(int $storeProductId, int $id): ?StoreProductSocialPost
    {
        return $this->query()->where('store_product_id', $storeProductId)->whereKey($id)->first();
    }
}
