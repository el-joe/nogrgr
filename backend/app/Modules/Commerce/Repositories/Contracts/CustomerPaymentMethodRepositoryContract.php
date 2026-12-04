<?php

namespace App\Modules\Commerce\Repositories\Contracts;

use App\Modules\Commerce\Models\CustomerPaymentMethod;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Saved payment methods of customers (tenant DB, tokens only).
 *
 * @extends RepositoryContract<CustomerPaymentMethod>
 */
interface CustomerPaymentMethodRepositoryContract extends RepositoryContract
{
    /**
     * @return Collection<int, CustomerPaymentMethod> default first, then newest
     */
    public function forCustomer(int $customerId): Collection;

    public function findForCustomer(int $customerId, int $id): ?CustomerPaymentMethod;

    public function clearDefault(int $customerId): void;
}
