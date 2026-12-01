<?php

namespace App\Modules\Catalog\DataTables\Vendor;

use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use App\Modules\Catalog\Services\Requests\TenantChangeService;
use App\Modules\Catalog\Services\Requests\VendorRequestService;
use App\Shared\DataTables\BaseDataTable;
use Illuminate\Database\Eloquent\Builder;
use Yajra\DataTables\EloquentDataTable;

/**
 * Vendor › Requests "store changes" tab (plan B8: tenant changes): the store's own
 * countries / categories change requests (ADM-018i reviews them). Filters: status, type.
 * Columns (JSON, strings HTML-escaped): id, type, type_label, added (names), removed
 * (names), status, status_label, status_tone, admin_note (the review note the admin
 * writes for the store), created_at, reviewed_at (ISO 8601); HTML cells of the Store
 * changes page table: change_cell, status_cell, note_cell, date_cell.
 *
 * @extends BaseDataTable<TenantChangeRequest>
 */
final class VendorTenantChangesDataTable extends BaseDataTable
{
    public const FILTERS = ['status', 'type'];

    public function __construct(private readonly TenantChangeService $changes) {}

    protected function query(): Builder
    {
        return $this->changes->listing(['tenant_id' => VendorRequestService::tenantId()]);
    }

    protected function filter(Builder $query, array $filters): Builder
    {
        return $this->changes->listing([...$filters, 'tenant_id' => VendorRequestService::tenantId()]);
    }

    protected function configure(EloquentDataTable $table): EloquentDataTable
    {
        $direction = static fn (string $order): string => $order === 'desc' ? 'desc' : 'asc';

        return $table
            ->filter(static fn (): null => null)
            ->orderColumn('created_at', static fn (Builder $query, string $order) => $query->orderBy('catalog_tenant_change_requests.id', $direction($order)))
            ->addColumn('type_label', static fn (TenantChangeRequest $request): string => $request->type->label())
            ->addColumn('added', fn (TenantChangeRequest $request): array => array_values($this->changes->names($request->type, $request->addedIds())))
            ->addColumn('removed', fn (TenantChangeRequest $request): array => array_values($this->changes->names($request->type, $request->removedIds())))
            ->addColumn('status_label', static fn (TenantChangeRequest $request): string => $request->status->label())
            ->addColumn('status_tone', static fn (TenantChangeRequest $request): string => $request->status->tone())
            ->editColumn('type', static fn (TenantChangeRequest $request): string => $request->type->value)
            ->editColumn('status', static fn (TenantChangeRequest $request): string => $request->status->value)
            ->editColumn('created_at', static fn (TenantChangeRequest $request): ?string => $request->created_at?->toIso8601String())
            ->editColumn('reviewed_at', static fn (TenantChangeRequest $request): ?string => $request->reviewed_at?->toIso8601String())
            ->addColumn('change_cell', fn (TenantChangeRequest $request): string => view('catalog::vendor.requests._tenant-change-cell', [
                'request' => $request,
                'added' => array_values($this->changes->names($request->type, $request->addedIds())),
                'removed' => array_values($this->changes->names($request->type, $request->removedIds())),
            ])->render())
            ->addColumn('status_cell', static fn (TenantChangeRequest $request): string => view('catalog::vendor.requests._tenant-status-cell', ['request' => $request])->render())
            ->addColumn('note_cell', static fn (TenantChangeRequest $request): string => filled($request->admin_note) ? (string) $request->admin_note : (string) __('catalog::vendor_requests.changes.no_note'))
            ->addColumn('date_cell', static fn (TenantChangeRequest $request): string => view('catalog::vendor.requests._tenant-date-cell', ['request' => $request])->render())
            ->rawColumns(['change_cell', 'status_cell', 'date_cell'])
            ->only(['id', 'type', 'type_label', 'added', 'removed', 'status', 'status_label', 'status_tone', 'admin_note', 'created_at', 'reviewed_at', 'change_cell', 'status_cell', 'note_cell', 'date_cell']);
    }
}
