<?php

namespace App\Modules\Commerce\Repositories\Eloquent;

use App\Modules\Commerce\Models\CustomerCreditEntry;
use App\Modules\Commerce\Repositories\Contracts\CustomerCreditRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends BaseRepository<CustomerCreditEntry>
 */
class CustomerCreditRepository extends BaseRepository implements CustomerCreditRepositoryContract
{
    protected function model(): string
    {
        return CustomerCreditEntry::class;
    }

    public function balance(int $customerId): int
    {
        return (int) ($this->latest($customerId)?->getRawOriginal('balance_after_minor') ?? 0);
    }

    public function lockedBalance(int $customerId): int
    {
        return (int) ($this->latest($customerId, lock: true)?->getRawOriginal('balance_after_minor') ?? 0);
    }

    public function append(int $customerId, string $type, int $amountMinor, int $balanceAfterMinor, ?string $reference, ?string $note): CustomerCreditEntry
    {
        return CustomerCreditEntry::query()->create([
            'customer_id' => $customerId, 'type' => $type, 'amount_minor' => $amountMinor,
            'balance_after_minor' => $balanceAfterMinor, 'reference' => $reference, 'note' => $note,
        ]);
    }

    public function page(int $customerId, int $perPage, int $page): LengthAwarePaginator
    {
        return CustomerCreditEntry::query()->where('customer_id', $customerId)
            ->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
    }

    private function latest(int $customerId, bool $lock = false): ?CustomerCreditEntry
    {
        return CustomerCreditEntry::query()->where('customer_id', $customerId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->orderByDesc('id')->first();
    }
}
