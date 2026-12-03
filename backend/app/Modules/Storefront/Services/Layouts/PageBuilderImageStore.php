<?php

namespace App\Modules\Storefront\Services\Layouts;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Images of page-builder sections (image + text) on the store's tenant `public` disk,
 * served from /tenancy/assets/ like store banners. Stored as AVIF (ImagePlacement::PageBuilder).
 */
class PageBuilderImageStore
{
    public const DIRECTORY = 'storefront/page-builder';

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    public function store(UploadedFile $file): string
    {
        return $this->optimizer->store($file, self::DIRECTORY, 'public', ImagePlacement::PageBuilder)->path;
    }

    public static function url(string $path): string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$path
            : Storage::disk('public')->url($path);
    }
}
