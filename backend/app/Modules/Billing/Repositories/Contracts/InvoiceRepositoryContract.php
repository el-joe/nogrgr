<?php

namespace App\Modules\Billing\Repositories\Contracts;

use App\Modules\Billing\Models\Invoice;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * @extends RepositoryContract<Invoice>
 */
interface InvoiceRepositoryContract extends RepositoryContract
{
    /**
     * @param  array<string, mixed>  $filters  status, type, search, owner_id, tenant_id
     * @return Builder<Invoice>
     */
    public function listing(array $filters = []): Builder;

    public function findWithItems(int $id): Invoice;

    /**
     * @return array<string, int> status value => count
     */
    public function countsByStatus(): array;

    /**
     * Unpaid invoices (they wait for the store to pay), optionally scoped by the listing
     * filters owner_id / tenant_id.
     *
     * @param  array{owner_id?: int, tenant_id?: int}  $scope
     */
    public function countUnpaid(array $scope = []): int;

    /**
     * Paid store invoices (all stores, or the given ones), oldest first — the ledger back-fill source.
     *
     * @param  list<int>|null  $tenantIds
     * @return LazyCollection<int, Invoice>
     */
    public function paidCursor(?array $tenantIds = null): LazyCollection;
}
