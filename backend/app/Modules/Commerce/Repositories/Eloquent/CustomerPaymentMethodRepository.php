<?php

namespace App\Modules\Commerce\Repositories\Eloquent;

use App\Modules\Commerce\Models\CustomerPaymentMethod;
use App\Modules\Commerce\Repositories\Contracts\CustomerPaymentMethodRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<CustomerPaymentMethod>
 */
class CustomerPaymentMethodRepository extends BaseRepository implements CustomerPaymentMethodRepositoryContract
{
    protected function model(): string
    {
        return CustomerPaymentMethod::class;
    }

    public function forCustomer(int $customerId): Collection
    {
        return CustomerPaymentMethod::query()->where('customer_id', $customerId)
            ->orderByDesc('is_default')->orderByDesc('id')->get();
    }

    public function findForCustomer(int $customerId, int $id): ?CustomerPaymentMethod
    {
        return CustomerPaymentMethod::query()->where('customer_id', $customerId)->whereKey($id)->first();
    }

    public function clearDefault(int $customerId): void
    {
        CustomerPaymentMethod::query()->where('customer_id', $customerId)->update(['is_default' => false]);
    }
}
