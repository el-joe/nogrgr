<?php

namespace App\Modules\Commerce\Repositories\Contracts;

use App\Modules\Commerce\Models\CustomerCreditEntry;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Customer store-credit ledger (tenant DB).
 *
 * @extends RepositoryContract<CustomerCreditEntry>
 */
interface CustomerCreditRepositoryContract extends RepositoryContract
{
    /**
     * Running balance in USD minor units (the last entry's balance, 0 when none).
     */
    public function balance(int $customerId): int;

    /**
     * Locks the customer's ledger rows for the running transaction and returns the balance.
     */
    public function lockedBalance(int $customerId): int;

    public function append(int $customerId, string $type, int $amountMinor, int $balanceAfterMinor, ?string $reference, ?string $note): CustomerCreditEntry;

    /**
     * @return LengthAwarePaginator<int, CustomerCreditEntry> newest first
     */
    public function page(int $customerId, int $perPage, int $page): LengthAwarePaginator;
}
