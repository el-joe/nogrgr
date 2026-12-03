<?php

namespace App\Modules\Commerce\Services\Promotions;

use App\Modules\Commerce\DTOs\FlashSaleData;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Enums\PromotionKind;
use App\Modules\Commerce\Events\PromotionsChanged;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Repositories\Contracts\FlashSaleRepositoryContract;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Central flash sales (ADM-026 / 026a): products (central), %, dates, countries, stores,
 * optional banner on the central `public` disk (promotions/flash-sales/…).
 */
class FlashSaleService
{
    public const BANNER_DIRECTORY = 'promotions/flash-sales';

    public function __construct(private readonly FlashSaleRepositoryContract $sales) {}

    public function create(FlashSaleData $data): FlashSale
    {
        $sale = DB::connection((new FlashSale)->getConnectionName())->transaction(function () use ($data): FlashSale {
            /** @var FlashSale $sale */
            $sale = $this->sales->create([...$data->attributes(), 'store_scope' => $data->storeScope]);
            $this->sales->syncTargets($sale, $data->productIds, $data->countryIds, $data->tenantIds);

            return $sale;
        });

        $this->storeBanner($sale, $data->banner, $data->mobileBanner, $data->removeBanner);
        $this->changed($sale);

        return $sale;
    }

    public function update(FlashSale $sale, FlashSaleData $data, bool $keepOldFiles = false): FlashSale
    {
        DB::connection($sale->getConnectionName())->transaction(function () use ($sale, $data): void {
            $this->sales->update($sale, [...$data->attributes(), 'store_scope' => $data->storeScope]);
            $this->sales->syncTargets($sale, $data->productIds, $data->countryIds, $data->tenantIds);
        });

        $this->storeBanner($sale, $data->banner, $data->mobileBanner, $data->removeBanner, $keepOldFiles);
        $this->changed($sale);

        return $sale;
    }

    public function setActive(FlashSale $sale, bool $active): void
    {
        $this->sales->update($sale, ['is_active' => $active]);
        $this->changed($sale);
    }

    public function delete(FlashSale $sale): void
    {
        $this->sales->delete($sale);
        $this->changed($sale);
    }

    /**
     * @return array{live: int, scheduled: int, ended: int}
     */
    public function tabCounts(): array
    {
        return $this->sales->tabCounts();
    }

    /**
     * Swaps the sale's desktop + phone banner only (demo art refresh, decision #214);
     * `$keepOldFiles` leaves the replaced files on disk.
     */
    public function replaceBanner(FlashSale $sale, UploadedFile $banner, UploadedFile $mobileBanner, bool $keepOldFiles = false): void
    {
        $this->storeBanner($sale, $banner, $mobileBanner, false, $keepOldFiles);
        $this->changed($sale);
    }

    /**
     * Desktop (ImagePlacement::FlashSale) and phone (BannerMobile) banner, sizes stored so the
     * panels can flag art that is not the standard 1440 × 160 / 780 × 208 (decision #214).
     */
    private function storeBanner(FlashSale $sale, ?UploadedFile $banner, ?UploadedFile $mobileBanner, bool $remove = false, bool $keepOldFiles = false): void
    {
        $old = [$sale->banner_path, $sale->mobile_banner_path];
        $optimizer = app(ImageOptimizer::class);
        $attributes = [];

        if ($banner !== null) {
            $stored = $optimizer->store($banner, self::BANNER_DIRECTORY, 'public', ImagePlacement::FlashSale);
            $attributes += ['banner_path' => $stored->path, 'banner_width' => $stored->width, 'banner_height' => $stored->height];
        }

        if ($mobileBanner !== null) {
            $stored = $optimizer->store($mobileBanner, self::BANNER_DIRECTORY, 'public', ImagePlacement::BannerMobile);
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

    private function changed(FlashSale $sale): void
    {
        PromotionsChanged::dispatch(PromotionKind::FlashSale, DiscountSource::Central, $sale->id);
    }
}
