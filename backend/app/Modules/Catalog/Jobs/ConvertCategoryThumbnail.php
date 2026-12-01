<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryContract;
use App\Modules\Catalog\Services\Media\ImageVariantConverter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Legacy (pre-#170) conversion: builds the webp / avif derivatives of a category
 * thumbnail. New uploads are stored as AVIF synchronously (ImageOptimizer) and never
 * dispatch it; on an already-AVIF thumbnail it only records `thumbnail_avif_path` =
 * `thumbnail_path` (no re-encode). A thumbnail replaced meanwhile is ignored.
 */
class ConvertCategoryThumbnail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $categoryId) {}

    public function handle(CategoryRepositoryContract $categories, ImageVariantConverter $converter): void
    {
        /** @var Category|null $category */
        $category = $categories->find($this->categoryId);
        $path = $category?->thumbnail_path;

        if ($category === null || $path === null) {
            return;
        }

        if (str_ends_with(strtolower($path), '.avif')) {
            $categories->update($category, ['thumbnail_avif_path' => $path, 'thumbnail_webp_path' => null]);

            return;
        }

        $variants = $converter->convert(Category::THUMBNAIL_DISK, $path);

        if ($category->refresh()->thumbnail_path !== $path) {
            return;
        }

        $categories->update($category, [
            'thumbnail_webp_path' => $variants['webp'],
            'thumbnail_avif_path' => $variants['avif'],
        ]);
    }
}
