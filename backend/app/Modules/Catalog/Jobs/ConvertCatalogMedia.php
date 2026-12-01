<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Enums\MediaConversionStatus;
use App\Modules\Catalog\Models\CatalogMedia;
use App\Modules\Catalog\Services\Media\ImageVariantConverter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Legacy (pre-#170) conversion: writes the webp / avif derivatives of one gallery image
 * and records the state shown on the product media tab (pending → done / failed). New
 * uploads are stored as AVIF synchronously by the ImageOptimizer and never dispatch it;
 * on an already-AVIF main file it only marks the row done (no re-encode).
 */
class ConvertCatalogMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $mediaId) {}

    public function handle(ImageVariantConverter $converter): void
    {
        $media = CatalogMedia::query()->find($this->mediaId);

        if ($media === null) {
            return;
        }

        if ($media->isOptimized()) {
            $media->forceFill([
                'avif_path' => $media->path,
                'webp_path' => null,
                'conversion_status' => MediaConversionStatus::Done,
            ])->save();

            return;
        }

        $variants = $converter->convert($media->disk, $media->path);

        $media->forceFill([
            'webp_path' => $variants['webp'],
            'avif_path' => $variants['avif'],
            'conversion_status' => $variants['webp'] === null && $variants['avif'] === null ? MediaConversionStatus::Skipped : MediaConversionStatus::Done,
        ])->save();
    }

    public function failed(?Throwable $exception): void
    {
        CatalogMedia::query()->whereKey($this->mediaId)->update(['conversion_status' => MediaConversionStatus::Failed->value]);
    }
}
