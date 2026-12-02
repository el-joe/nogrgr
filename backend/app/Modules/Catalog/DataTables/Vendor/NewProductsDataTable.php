<?php

namespace App\Modules\Catalog\DataTables\Vendor;

use App\Modules\Catalog\Enums\NewProductTab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\Vendor\NewProductReviewService;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\EloquentDataTable;

/**
 * Vendor › Products › New products (VEN-011, decision #181): central products pending the
 * store's review, or the ones it rejected — newest first, selectable for the bulk actions.
 *
 * @extends BaseDataTable<Product>
 */
final class NewProductsDataTable extends BaseDataTable
{
    /**
     * @var array<string, mixed>
     */
    private array $filters = [];

    private NewProductTab $tab = NewProductTab::Pending;

    public function __construct(private readonly NewProductReviewService $review) {}

    public function forTab(NewProductTab $tab): self
    {
        $this->tab = $tab;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function toJson(array $filters = []): JsonResponse
    {
        $this->filters = $filters;

        return parent::toJson($filters);
    }

    protected function query(): Builder
    {
        return $this->review->listing($this->tab, $this->filters)->with('media')->orderByDesc('products.published_at')->orderByDesc('products.id');
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        $tab = $this->tab;

        return $table
            ->filter(static fn (): null => null)
            ->order(static fn (): null => null)
            ->addColumn('card', static fn (Product $product): string => view('catalog::vendor.products._new-card', ['product' => $product, 'tab' => $tab])->render())
            ->rawColumns(['card'])
            ->only(['id', 'card']);
    }
}
