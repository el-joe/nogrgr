<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Services\ImageSearch\ImageSearchService;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Shared\Services\BaseService;
use Illuminate\Http\UploadedFile;

/**
 * Vendor › Products image search (VEN-010, BA §3.2 "image search"): the photo is matched
 * against the store's imported products (shared image index, plan quota "image_searches");
 * the list then filters by the returned ids (`image_ids[]`, best match first). The photo is
 * never stored.
 */
class StoreProductImageSearchService extends BaseService
{
    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly ImageSearchService $search,
    ) {}

    public function available(): bool
    {
        return AiActions::available(AiAction::ImageSearch);
    }

    /**
     * Store product id => match 0..100, best first.
     *
     * @return array<int, int>
     *
     * @throws AiQuotaExceededException|AiRequestException
     */
    public function search(UploadedFile $photo): array
    {
        $candidates = $this->store->query()->central()->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $binary = (string) file_get_contents($photo->getRealPath());
        $scores = $this->search->search($binary, (string) $photo->getMimeType(), $candidates, StoreCatalogService::tenantId());

        return array_map(static fn (float $score): int => (int) round(max(0.0, min(1.0, $score)) * 100), $scores);
    }
}
