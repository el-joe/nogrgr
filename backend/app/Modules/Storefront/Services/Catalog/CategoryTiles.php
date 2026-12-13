<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Models\Category;

/**
 * Round category tiles of the Elora listing rail (Figma 1:17317): the category's own
 * image, else a photo of one of the products in it (its descendants included), so no tile
 * is left as a bare initial while the category has products.
 */
class CategoryTiles
{
    public function __construct(
        private readonly CategoryCatalog $categories,
        private readonly ProductIndex $index,
    ) {}

    /**
     * @param  list<Category>  $categories
     * @return list<array{category: Category, image: string|null}>
     */
    public function make(array $categories): array
    {
        $used = [];
        $tiles = [];

        foreach ($categories as $category) {
            $image = $category->thumbnailUrl();

            if ($image === null) {
                $image = $this->index->imageInCategories($this->categories->scopeIds($category), array_keys($used));

                if ($image !== null) {
                    $used[$image] = true;
                }
            }

            $tiles[] = ['category' => $category, 'image' => $image];
        }

        return $tiles;
    }
}
