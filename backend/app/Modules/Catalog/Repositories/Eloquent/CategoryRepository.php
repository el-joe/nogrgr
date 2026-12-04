<?php

namespace App\Modules\Catalog\Repositories\Eloquent;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Enums\RecordStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use App\Shared\Support\RequestMemo;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Category>
 */
class CategoryRepository extends BaseRepository implements CategoryRepositoryContract
{
    /** RequestMemo key of activeTopLevel(); every category write forgets it (model events, savePositions). */
    public const TOP_LEVEL_MEMO = 'catalog-top-categories';

    protected function model(): string
    {
        return Category::class;
    }

    public function allForTree(bool $withCounts = true): Collection
    {
        return $this->query()
            ->when($withCounts, static fn ($query) => $query->withCount('products'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function activeTopLevel(): Collection
    {
        $load = fn (): Collection => $this->query()
            ->whereNull('parent_id')
            ->where('status', RecordStatus::Active)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name']);

        // Remembered per HTTP request only (a vendor page asks ~10 times); commands, jobs and seeders always read.
        return app()->runningInConsole() ? $load() : RequestMemo::remember(self::TOP_LEVEL_MEMO, $load);
    }

    public function idsWithPublishedProducts(): array
    {
        $product = new Product;

        return array_map('intval', $product->getConnection()->table('category_product')
            ->join($product->getTable(), $product->qualifyColumn('id'), '=', 'category_product.product_id')
            ->where($product->qualifyColumn('status'), ProductStatus::Published->value)
            ->distinct()
            ->pluck('category_product.category_id')
            ->all());
    }

    public function parentMap(): array
    {
        /** @var array<int, int|null> $map */
        $map = $this->query()->pluck('parent_id', 'id')->map(static fn (mixed $parent): ?int => $parent === null ? null : (int) $parent)->all();

        return $map;
    }

    public function savePositions(array $positions): void
    {
        foreach ($positions as $id => $position) {
            $this->query()->whereKey($id)->update([
                'parent_id' => $position['parent_id'],
                'sort_order' => $position['sort_order'],
            ]);
        }

        RequestMemo::forget(self::TOP_LEVEL_MEMO);
    }

    public function nextSortOrder(?int $parentId): int
    {
        $max = $this->query()->where('parent_id', $parentId)->max('sort_order');

        return $max === null ? 0 : (int) $max + 1;
    }

    public function slugExists(string $slug, ?int $ignoreId = null): bool
    {
        return $this->query()
            ->withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId !== null, static fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    public function hasChildren(Category $category): bool
    {
        return $this->query()->where('parent_id', $category->id)->exists();
    }

    public function productsInOrder(Category $category): Collection
    {
        /** @var Collection<int, Product> $products */
        $products = $category->products()->with('media')->orderBy('products.id')->get();

        return $products;
    }

    public function productIds(Category $category): array
    {
        return array_map('intval', $category->products()->pluck('products.id')->all());
    }

    public function saveProductOrder(Category $category, array $productIds): void
    {
        foreach (array_values($productIds) as $position => $productId) {
            $category->products()->updateExistingPivot($productId, ['sort_order' => $position]);
        }
    }
}
