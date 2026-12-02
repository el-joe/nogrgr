<?php

namespace App\Modules\Ai\DataTables;

use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Repositories\Contracts\TrustedRetailerRepositoryContract;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Yajra\DataTables\EloquentDataTable;

/**
 * Admin › Integrations › AI › Trusted retailers: retailer, domain, country, state, actions.
 *
 * @extends BaseDataTable<TrustedRetailer>
 */
final class TrustedRetailersDataTable extends BaseDataTable
{
    public const FILTERS = ['search', 'country_id'];

    public function __construct(private readonly TrustedRetailerRepositoryContract $retailers) {}

    protected function query(): Builder
    {
        return $this->retailers->query()->select('ai_trusted_retailers.*')->with('country');
    }

    protected function filter(Builder $query, array $filters): Builder
    {
        $country = (int) ($filters['country_id'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));

        return $query
            ->when($country > 0, static fn (Builder $query) => $query->where('country_id', $country))
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(static fn (Builder $where) => $where->where('name', 'like', $term)->orWhere('domain', 'like', $term));
            });
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        return $table
            ->filter(static fn (): null => null)
            ->editColumn('name', static fn (TrustedRetailer $retailer): string => '<span class="font-medium text-ink">'.e($retailer->name).'</span>')
            ->editColumn('domain', static fn (TrustedRetailer $retailer): string => '<a class="text-ink-brand hover:underline" dir="ltr" target="_blank" rel="noopener noreferrer" href="https://'.e($retailer->domain).'">'.e($retailer->domain).'</a>')
            ->addColumn('country', static fn (TrustedRetailer $retailer): string => e(trim(($retailer->country->flag ?? '').' '.$retailer->country->name)))
            ->editColumn('is_active', static fn (TrustedRetailer $retailer): string => view('ai::admin.retailers._status', ['retailer' => $retailer])->render())
            ->addColumn('actions', static fn (TrustedRetailer $retailer): string => view('ai::admin.retailers._actions', ['retailer' => $retailer])->render())
            ->orderColumn('country', static fn (Builder $query, string $order) => $query->orderBy('country_id', $order === 'desc' ? 'desc' : 'asc')->orderBy('name'))
            ->rawColumns(['name', 'domain', 'is_active', 'actions']);
    }
}
