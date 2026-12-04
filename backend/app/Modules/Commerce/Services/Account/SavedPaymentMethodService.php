<?php

namespace App\Modules\Commerce\Services\Account;

use App\Modules\Commerce\Exceptions\CommerceException;
use App\Modules\Commerce\Models\CustomerPaymentMethod;
use App\Modules\Commerce\Repositories\Contracts\CustomerPaymentMethodRepositoryContract;
use App\Modules\Identity\Models\Customer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saved payment methods (Account › Payment methods): list, make default, remove. Only
 * gateway token references and display data are kept; `remember()` is what a gateway
 * integration calls after a customer ticks "save this card" (raw card data never reaches us).
 */
class SavedPaymentMethodService
{
    public function __construct(private readonly CustomerPaymentMethodRepositoryContract $methods) {}

    /**
     * @return Collection<int, CustomerPaymentMethod>
     */
    public function forCustomer(Customer $customer): Collection
    {
        return $this->methods->forCustomer($customer->id);
    }

    public function remember(Customer $customer, string $gatewayCode, string $providerReference, string $brand, string $last4, int $expMonth, int $expYear): CustomerPaymentMethod
    {
        return DB::connection((new CustomerPaymentMethod)->getConnectionName())->transaction(function () use ($customer, $gatewayCode, $providerReference, $brand, $last4, $expMonth, $expYear): CustomerPaymentMethod {
            $first = $this->methods->forCustomer($customer->id)->isEmpty();

            return $this->methods->create([
                'customer_id' => $customer->id, 'gateway_code' => $gatewayCode, 'provider_reference' => $providerReference,
                'brand' => strtolower($brand), 'last4' => $last4, 'exp_month' => $expMonth, 'exp_year' => $expYear, 'is_default' => $first,
            ]);
        });
    }

    public function makeDefault(Customer $customer, int $id): void
    {
        $method = $this->own($customer, $id);

        DB::connection($method->getConnectionName())->transaction(function () use ($customer, $method): void {
            $this->methods->clearDefault($customer->id);
            $this->methods->update($method, ['is_default' => true]);
        });
    }

    public function remove(Customer $customer, int $id): void
    {
        $method = $this->own($customer, $id);

        DB::connection($method->getConnectionName())->transaction(function () use ($customer, $method): void {
            $this->methods->delete($method);

            if ($method->is_default && ($next = $this->methods->forCustomer($customer->id)->first()) !== null) {
                $this->methods->update($next, ['is_default' => true]);
            }
        });
    }

    private function own(Customer $customer, int $id): CustomerPaymentMethod
    {
        return $this->methods->findForCustomer($customer->id, $id)
            ?? throw new CommerceException(__st('payment_methods.errors.not_found'), 404, 'not_found');
    }
}
