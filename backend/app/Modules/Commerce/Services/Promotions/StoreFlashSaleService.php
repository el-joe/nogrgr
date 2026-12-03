<?php

namespace App\Modules\Commerce\Services\Promotions;

use App\Modules\Commerce\DTOs\FlashSaleData;
use App\Modules\Commerce\DTOs\Promotions\ProductRef;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Enums\PromotionKind;
use App\Modules\Commerce\Events\PromotionsChanged;
use App\Modules\Commerce\Models\StoreFlashSale;
use App\Modules\Commerce\Repositories\Contracts\StoreFlashSaleRepositoryContract;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Store-owned flash sales (VEN-041 service API). Products are typed refs (central or
 * own); the banner lives on the store's tenant-suffixed `public` disk.
 */
class StoreFlashSaleService
{
    public function __construct(private readonly StoreFlashSaleRepositoryContract $sales) {}

    public function create(FlashSaleData $data): StoreFlashSale
    {
        $tenantId = (int) StoreContext::tenant()->getTenantKey();

        $sale = DB::connection((new StoreFlashSale)->getConnectionName())->transaction(function () use ($data): StoreFlashSale {
            /** @var StoreFlashSale $sale */
            $sale = $this->sales->create($data->attributes());
            $this->sales->syncTargets($sale, $data->products, $data->countryIds);

            return $sale;
        });

        $this->storeBanner($sale, $data->banner, $data->mobileBanner, $data->removeBanner);
        PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Vendor, $sale->id, $tenantId);

        return $sale;
    }

    public function update(StoreFlashSale $sale, FlashSaleData $data, bool $keepOldFiles = false): StoreFlashSale
    {
        $tenantId = (int) StoreContext::tenant()->getTenantKey();

        DB::connection($sale->getConnectionName())->transaction(function () use ($sale, $data): void {
            $this->sales->update($sale, $data->attributes());
            $this->sales->syncTargets($sale, $data->products, $data->countryIds);
        });

        $this->storeBanner($sale, $data->banner, $data->mobileBanner, $data->removeBanner, $keepOldFiles);
        PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Vendor, $sale->id, $tenantId);

        return $sale;
    }

    public function delete(StoreFlashSale $sale): void
    {
        $tenantId = (int) StoreContext::tenant()->getTenantKey();
        $this->sales->delete($sale);

        PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Vendor, $sale->id, $tenantId);
    }

    /**
     * VEN-041b: adds a product to one of the store's sales; false when already there.
     */
    public function attachProduct(StoreFlashSale $sale, ProductRef $product): bool
    {
        $tenantId = (int) StoreContext::tenant()->getTenantKey();
        $attached = $this->sales->attachProduct($sale, $product);

        if ($attached) {
            PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Vendor, $sale->id, $tenantId);
        }

        return $attached;
    }

    /**
     * Swaps the sale's desktop + phone banner only (demo art refresh, decision #214);
     * `$keepOldFiles` leaves the replaced files on disk.
     */
    public function replaceBanner(StoreFlashSale $sale, UploadedFile $banner, UploadedFile $mobileBanner, bool $keepOldFiles = false): void
    {
        $this->storeBanner($sale, $banner, $mobileBanner, false, $keepOldFiles);
        PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Vendor, $sale->id, (int) StoreContext::tenant()->getTenantKey());
    }

    /**
     * Desktop (ImagePlacement::FlashSale) and phone (BannerMobile) banner, sizes stored so the
     * panels can flag art that is not the standard 1440 × 160 / 780 × 208 (decision #214).
     */
    private function storeBanner(StoreFlashSale $sale, ?UploadedFile $banner, ?UploadedFile $mobileBanner, bool $remove = false, bool $keepOldFiles = false): void
    {
        $old = [$sale->banner_path, $sale->mobile_banner_path];
        $optimizer = app(ImageOptimizer::class);
        $attributes = [];

        if ($banner !== null) {
            $stored = $optimizer->store($banner, FlashSaleService::BANNER_DIRECTORY, 'public', ImagePlacement::FlashSale);
            $attributes += ['banner_path' => $stored->path, 'banner_width' => $stored->width, 'banner_height' => $stored->height];
        }

        if ($mobileBanner !== null) {
            $stored = $optimizer->store($mobileBanner, FlashSaleService::BANNER_DIRECTORY, 'public', ImagePlacement::BannerMobile);
            $attributes += ['mobile_banner_path' => $stored->path, 'mobile_banner_width' => $stored->width, 'mobile_banner_height' => $stored->height];
        }

        if ($remove && $banner === null) {
            $attributes = ['banner_path' => null, 'banner_width' => null, 'banner_height' => null, 'mobile_banner_path' => null, 'mobile_banner_width' => null, 'mobile_banner_height' => null];
        }

        if ($attributes === []) {
            return;
        }

        $this->sales->update($sale, $attributes);

        if ($keepOldFiles) {
            return;
        }

        foreach (array_diff(array_filter($old), [$sale->banner_path, $sale->mobile_banner_path]) as $path) {
            $optimizer->delete('public', $path);
        }
    }
}
