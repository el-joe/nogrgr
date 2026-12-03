<?php

namespace App\Modules\Storefront\Services\Banners;

use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Http\UploadedFile;

/**
 * Banner image files on the `public` disk: central context = the platform disk,
 * tenant context = the store's tenant-suffixed disk (served from /tenancy/assets/).
 * Stored as AVIF through the shared ImageOptimizer (desktop art = Banner, phone art =
 * BannerMobile) and records the stored pixel size so the storefront can reserve the
 * space (no layout shift).
 */
class BannerImageStore
{
    public const DIRECTORY = 'storefront/banners';

    public const DISK = 'public';

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    /**
     * @return array{path: string, width: int|null, height: int|null}
     */
    public function store(UploadedFile $file, ImagePlacement $placement = ImagePlacement::Banner): array
    {
        $stored = $this->optimizer->store($file, self::DIRECTORY, self::DISK, $placement);

        return ['path' => $stored->path, 'width' => $stored->width, 'height' => $stored->height];
    }

    /**
     * Converts a local file (demo seeder) onto the disk.
     *
     * @return array{path: string, width: int|null, height: int|null}
     */
    public function storeLocal(string $source, ImagePlacement $placement = ImagePlacement::Banner, ?string $name = null): array
    {
        $stored = $this->optimizer->storeLocal($source, self::DIRECTORY, self::DISK, $placement, $name);

        return ['path' => $stored->path, 'width' => $stored->width, 'height' => $stored->height];
    }

    /**
     * Deletes the files and every sized copy written for them.
     */
    public function delete(?string ...$paths): void
    {
        foreach ($paths as $path) {
            $this->optimizer->delete(self::DISK, $path);
        }
    }
}
