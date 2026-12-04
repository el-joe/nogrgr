<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\DTOs\Vendor\StoreCategoryRow;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyReader;
use App\Modules\Catalog\Support\StoreCategoryRef;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\StoreOwnCategory;
use Illuminate\Database\Eloquent\Collection;

/**
 * Store categories: the active central categories the store places products in (store
 * placement category_ids, else central, via StoreCatalogReader → ProductIndex) plus their
 * ancestors, limited to the store's selling categories when it has any, plus the store's
 * own active categories (decision #74 / #79: StoreOwnCategory, negative ids, products via
 * `store_products.store_category_ids`, limited to their `country_ids`). Order = the store's
 * order (StoreTaxonomyReader). Feeds the header mega-dropdown, the mobile categories
 * browser, chips, category pages and the sitemap.
 */
class CategoryCatalog
{
    /**
     * @var Collection<int, Category>|null
     */
    private ?Collection $all = null;

    /**
     * @var array<int, true>|null
     */
    private ?array $visible = null;

    /** Request memos: listings and facets ask for these once per category (home: ~5 listings). */
    private ?Collection $visibleSorted = null;

    /** @var list<array{category: Category, children: list<Category>}>|null */
    private ?array $tree = null;

    /** @var array<int, list<int>> category id => its id and every descendant id */
    private array $scopes = [];

    /** @var array<int, list<int>>|null parent id => child ids, in all() order */
    private ?array $childIds = null;

    /** @var array<int, list<Category>>|null parent id => visible children, in visible() order */
    private ?array $visibleChildren = null;

    public function __construct(
        private readonly StorefrontCatalogRepositoryContract $repository,
        private readonly ProductIndex $index,
        private readonly StoreTaxonomyReader $taxonomy,
        private readonly StorefrontContext $context,
    ) {}

    /**
     * Visible categories keyed by id (tree order).
     *
     * @return Collection<int, Category>
     */
    public function visible(): Collection
    {
        if ($this->visibleSorted !== null) {
            return $this->visibleSorted;
        }

        $visible = $this->visibleIds();
        $order = $this->storeOrder();

        return $this->visibleSorted = $this->all()
            ->filter(static fn (Category $category): bool => isset($visible[$category->id]))
            ->sortBy(static fn (Category $category): int => $order[$category->id] ?? PHP_INT_MAX)
            ->keyBy('id');
    }

    /**
     * Top-level visible categories, each with `children` (visible sub-categories) set.
     *
     * @return list<array{category: Category, children: list<Category>}>
     */
    public function tree(): array
    {
        if ($this->tree !== null) {
            return $this->tree;
        }

        $visible = $this->visible();
        $tree = [];

        foreach ($visible as $category) {
            if ($category->parent_id === null || ! $visible->has($category->parent_id)) {
                $tree[] = [
                    'category' => $category,
                    'children' => $visible->filter(static fn (Category $child): bool => $child->parent_id === $category->id)->values()->all(),
                ];
            }
        }

        return $this->tree = $tree;
    }

    /**
     * Menu entries (show_in_menu) of the tree.
     *
     * @return list<array{category: Category, children: list<Category>}>
     */
    public function menu(): array
    {
        return array_values(array_filter($this->tree(), static fn (array $node): bool => $node['category']->show_in_menu));
    }

    public function findBySlug(string $slug): ?Category
    {
        return $this->visible()->first(static fn (Category $category): bool => $category->slug === $slug);
    }

    public function find(int $id): ?Category
    {
        return $this->all()->get($id);
    }

    /**
     * Visible direct children of a category.
     *
     * @return list<Category>
     */
    public function children(Category $category): array
    {
        if ($this->visibleChildren === null) {
            $this->visibleChildren = [];

            foreach ($this->visible() as $child) {
                if ($child->parent_id !== null) {
                    $this->visibleChildren[$child->parent_id][] = $child;
                }
            }
        }

        return $this->visibleChildren[$category->id] ?? [];
    }

    /**
     * The category and every descendant id (listing scope).
     *
     * @return list<int>
     */
    public function scopeIds(Category $category): array
    {
        if (isset($this->scopes[$category->id])) {
            return $this->scopes[$category->id];
        }

        if ($this->childIds === null) {
            $this->childIds = [];

            foreach ($this->all() as $child) {
                if ($child->parent_id !== null) {
                    $this->childIds[$child->parent_id][] = $child->id;
                }
            }
        }

        $ids = [$category->id];
        $seen = [$category->id => true];
        $queue = [$category->id];

        while ($queue !== []) {
            foreach ($this->childIds[array_shift($queue)] ?? [] as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $ids[] = $id;
                    $queue[] = $id;
                }
            }
        }

        return $this->scopes[$category->id] = $ids;
    }

    /**
     * Root → … → category chain (breadcrumbs).
     *
     * @return list<Category>
     */
    public function ancestry(Category $category): array
    {
        $chain = [$category];
        $guard = 0;

        while ($category->parent_id !== null && ($parent = $this->find($category->parent_id)) !== null && $guard++ < 10) {
            array_unshift($chain, $parent);
            $category = $parent;
        }

        return $chain;
    }

    /**
     * Deepest visible category of a product (breadcrumb / "in Category" link).
     *
     * @param  list<int>  $categoryIds
     */
    public function primaryFor(array $categoryIds): ?Category
    {
        $best = null;
        $depth = -1;
        $visible = $this->visibleIds();

        foreach ($categoryIds as $id) {
            $category = $this->find($id);

            if ($category !== null && isset($visible[$id]) && ($level = count($this->ancestry($category))) > $depth) {
                $best = $category;
                $depth = $level;
            }
        }

        return $best;
    }

    /**
     * @return Collection<int, Category>
     */
    private function all(): Collection
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $categories = $this->repository->activeCategories()->keyBy('id');
        $slugs = $categories->pluck('slug')->flip()->all();

        foreach ($this->ownRows() as $row) {
            $own = $row->own;
            $slug = (string) ($own->slug ?: 'c-'.$own->id);
            $slug = isset($slugs[$slug]) ? $slug.'-'.$own->id : $slug;
            $slugs[$slug] = true;
            $category = StoreOwnCategory::fromStore($own, $slug);
            $categories->put($category->id, $category);
        }

        return $this->all = $categories;
    }

    /**
     * @return array<int, true>
     */
    private function visibleIds(): array
    {
        if ($this->visible !== null) {
            return $this->visible;
        }

        $all = $this->all();
        $used = [];

        // The index head carries the used category ids: the menu never loads the products.
        foreach ($this->index->categoryIds() as $id) {
            $used[$id] = true;
        }

        $tenant = tenancy()->initialized ? tenant() : null;
        $selling = StoreSellingCategories::approved($tenant instanceof Tenant ? $tenant : null);
        $visible = [];

        foreach (array_keys($used) as $id) {
            $category = $all->get($id);
            $chain = [];
            $guard = 0;

            while ($category !== null && $guard++ < 10) {
                $chain[] = $category->id;
                $category = $category->parent_id !== null ? $all->get($category->parent_id) : null;
            }

            $own = $id < 0;

            // Central categories only inside the store's approved ones; none approved = none (#197).
            if ($chain === [] || (! $own && array_intersect($chain, $selling) === [])) {
                continue;
            }

            foreach ($chain as $chainId) {
                $visible[$chainId] = true;
            }
        }

        foreach ($this->taxonomy->categories() as $row) {
            if ($row->ref->isCentral() && ! $row->visible) {
                unset($visible[$row->ref->id]);
            }
        }

        return $this->visible = $visible;
    }

    /**
     * Store order of central categories (decision #74: hide / reorder central ones).
     *
     * @return array<int, int>
     */
    private function storeOrder(): array
    {
        $order = [];

        foreach ($this->taxonomy->categories() as $position => $row) {
            $order[$row->ref->isCentral() ? $row->ref->id : StoreOwnCategory::idFor($row->ref->id)] = $position;
        }

        return $order;
    }

    /**
     * Store product ids of a category in the store's category order (StoreTaxonomyReader
     * positions), used as the "Recommended" order of category pages.
     *
     * @return list<int>
     */
    public function productOrder(Category $category): array
    {
        $ref = $category instanceof StoreOwnCategory ? StoreCategoryRef::store($category->storeCategoryId()) : StoreCategoryRef::central($category->id);

        return $this->taxonomy->productIds($ref);
    }

    /**
     * Active store-own categories sold in the shopping country.
     *
     * @return list<StoreCategoryRow>
     */
    private function ownRows(): array
    {
        $countryId = $this->context->countryId();

        return array_values(array_filter($this->taxonomy->categories(), static function (StoreCategoryRow $row) use ($countryId): bool {
            if (! $row->isOwn() || ! $row->visible) {
                return false;
            }

            $countries = array_map('intval', $row->own->country_ids ?? []);

            return $countries === [] || ($countryId !== null && in_array($countryId, $countries, true));
        }));
    }
}
