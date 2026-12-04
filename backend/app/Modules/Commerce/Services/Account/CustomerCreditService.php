<?php

namespace App\Modules\Commerce\Services\Account;

use App\Modules\Commerce\Enums\CreditEntryType;
use App\Modules\Commerce\Exceptions\CommerceException;
use App\Modules\Commerce\Models\CustomerCreditEntry;
use App\Modules\Commerce\Repositories\Contracts\CustomerCreditRepositoryContract;
use App\Modules\Identity\Models\Customer;
use App\Shared\Money\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Store credit of a customer (Account › Credit balance): an append-only USD ledger.
 * Everything else (display currency) is a presentation conversion of this balance.
 */
class CustomerCreditService
{
    public function __construct(private readonly CustomerCreditRepositoryContract $credit) {}

    public function balance(Customer $customer): Money
    {
        return Money::ofMinor($this->credit->balance($customer->id));
    }

    /**
     * @return LengthAwarePaginator<int, CustomerCreditEntry>
     */
    public function history(Customer $customer, int $perPage = 15, int $page = 1): LengthAwarePaginator
    {
        return $this->credit->page($customer->id, $perPage, $page);
    }

    /**
     * Adds (positive) or spends (negative) credit; never below zero.
     */
    public function post(Customer $customer, CreditEntryType $type, Money $amount, ?string $reference = null, ?string $note = null): CustomerCreditEntry
    {
        if ($amount->isZero()) {
            throw new CommerceException(__st('credit.errors.zero'), 422, 'zero_amount');
        }

        return DB::connection((new CustomerCreditEntry)->getConnectionName())->transaction(function () use ($customer, $type, $amount, $reference, $note): CustomerCreditEntry {
            $balance = $this->credit->lockedBalance($customer->id) + $amount->minor;

            if ($balance < 0) {
                throw new CommerceException(__st('credit.errors.insufficient'), 422, 'insufficient_credit');
            }

            return $this->credit->append($customer->id, $type->value, $amount->minor, $balance, $reference, $note);
        });
    }
}
