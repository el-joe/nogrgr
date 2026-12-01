<?php

namespace App\Modules\Storefront\Services\Themes;

use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Http\UploadedFile;

/**
 * Theme and template-part preview images on the platform `public` disk (central context;
 * shown with object-contain everywhere), stored as AVIF (ImagePlacement::ThemePreview).
 */
class ThemeImageStore
{
    public const DIRECTORY = 'storefront/themes';

    public const DISK = 'public';

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    public function store(UploadedFile $file, string $folder = 'previews'): string
    {
        return $this->optimizer->store($file, self::DIRECTORY.'/'.$folder, self::DISK, ImagePlacement::ThemePreview)->path;
    }

    public function delete(?string $path): void
    {
        $this->optimizer->delete(self::DISK, $path, ImagePlacement::ThemePreview);
    }
}
