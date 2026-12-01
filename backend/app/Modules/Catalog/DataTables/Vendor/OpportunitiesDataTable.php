<?php

namespace App\Modules\Catalog\DataTables\Vendor;

use App\Modules\Catalog\DTOs\Vendor\OpportunityInsightData;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\Vendor\OpportunityInsightService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Yajra\DataTables\EloquentDataTable;

/**
 * Today's chances (VEN-015, BA §3.2): offered central products the platform sells above
 * cost, ranked by margin; every row carries the rendered `card` and its `insight` data
 * (OpportunityInsightData::toArray: score, trend, heat, competition, velocity, saturation,
 * your cost / suggested price / est. profit, below-market band, markets, added state).
 *
 * @extends BaseDataTable<Product>
 */
final class OpportunitiesDataTable extends BaseDataTable
{
    /**
     * @var array<string, mixed>
     */
    private array $filters = [];

    /**
     * @var list<int>|null
     */
    private ?array $imported = null;

    /** @var array<int, OpportunityInsightData> */
    private array $cache = [];

    public function __construct(
        private readonly StoreCatalogService $catalog,
        private readonly OpportunityInsightService $insights,
    ) {}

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
        return $this->insights->ranked($this->filters);
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        $this->imported ??= $this->catalog->importedCentralIds();

        return $table
            ->filter(static fn (): null => null)
            ->order(static fn (): null => null)
            ->addColumn('insight', fn (Product $product): array => $this->insight($product)->toArray())
            ->addColumn('card', fn (Product $product): string => view('catalog::vendor.opportunities._card', [
                'product' => $product,
                'added' => in_array($product->id, $this->imported ?? [], true),
                'insight' => $this->insight($product),
            ])->render())
            ->rawColumns(['card'])
            ->only(['id', 'card', 'insight']);
    }

    private function insight(Product $product): OpportunityInsightData
    {
        return $this->cache[$product->id] ??= $this->insights->insights([$product])[$product->id];
    }
}
