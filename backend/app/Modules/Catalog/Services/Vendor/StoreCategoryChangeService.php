<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Requests\TenantChangeSubmissionData;
use App\Modules\Catalog\DTOs\Vendor\CategoryChangeData;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Exceptions\RequestRuleException;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryContract;
use App\Modules\Catalog\Services\Requests\TenantChangeService;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\Auditor;
use App\Shared\Services\BaseService;
use LogicException;

/**
 * Vendor › Categories "request category change" (VEN-017, BA §3.2): the store sells only
 * in its selling_category_ids; adding / removing central top-level categories is a tenant
 * change request (type categories, requested = current ∪ added − removed) the admin approves in
 * ADM-018i. One pending categories request per store (TenantChangeService rule).
 */
class StoreCategoryChangeService extends BaseService
{
    public function __construct(
        private readonly TenantChangeService $changes,
        private readonly CategoryRepositoryContract $categories,
        private readonly Auditor $auditor,
        private readonly StoreCategoryQuota $quota,
    ) {}

    /**
     * Active top-level central categories the store does not sell yet (id => name).
     *
     * @return array<int, string>
     */
    public function addOptions(): array
    {
        $current = $this->currentIds();
        $options = [];

        foreach ($this->categories->activeTopLevel() as $category) {
            /** @var Category $category */
            if (! in_array((int) $category->id, $current, true)) {
                $options[(int) $category->id] = (string) $category->name;
            }
        }

        return $options;
    }

    public function pending(): ?TenantChangeRequest
    {
        return $this->changes->pendingFor($this->tenant()->id, TenantChangeType::Categories);
    }

    /**
     * Page block of the categories index: current names, addable options, pending request.
     *
     * @return array{current: array<int, string>, options: array<int, string>, pending: array{id: int, add: list<string>, remove: list<string>, created_at: string|null}|null, quota: array{all: bool, used: int, pending: int, projected: int, limit: int|null, remaining: int|null, at_limit: bool, over: bool}}
     */
    public function summary(): array
    {
        $pending = $this->pending();
        $summary = null;

        if ($pending !== null) {
            $names = $this->changes->names(TenantChangeType::Categories, array_values(array_unique([...$pending->addedIds(), ...$pending->removedIds()])));
            $summary = [
                'id' => $pending->id,
                'add' => array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $pending->addedIds()))),
                'remove' => array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $pending->removedIds()))),
                'created_at' => $pending->created_at?->toIso8601String(),
            ];
        }

        return [
            'current' => $this->changes->names(TenantChangeType::Categories, $this->currentIds()),
            'options' => $pending === null ? $this->addOptions() : [],
            'pending' => $summary,
            'quota' => $this->quota->status($this->tenant()),
        ];
    }

    /**
     * Plan quota message when the change would go beyond it (decision #201), else null.
     *
     * @param  list<int>  $add
     * @param  list<int>  $remove
     */
    public function quotaError(array $add, array $remove = []): ?string
    {
        try {
            $this->quota->assertCanRequest($this->tenant(), $this->requested($add, $remove));
        } catch (RequestRuleException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * @throws RequestRuleException a categories request is already pending, nothing would change, or the plan quota is reached
     */
    public function request(CategoryChangeData $data): TenantChangeRequest
    {
        $requested = $this->requested($data->add, $data->remove);

        $request = $this->changes->submit(new TenantChangeSubmissionData(
            tenantId: $this->tenant()->id,
            type: TenantChangeType::Categories,
            requestedIds: $requested,
            vendorNote: $data->reason,
            submittedBy: $data->submittedBy,
        ));
        $this->auditor->record('store.change_requested', $request, ['type' => TenantChangeType::Categories->value, 'add' => $data->add, 'remove' => $data->remove]);

        return $request;
    }

    /**
     * Ids the "remove" select accepts: the categories the store sells now.
     *
     * @return list<int>
     */
    public function removableIds(): array
    {
        return $this->currentIds();
    }

    /**
     * @param  list<int>  $add
     * @param  list<int>  $remove
     * @return list<int>
     */
    private function requested(array $add, array $remove): array
    {
        return array_values(array_diff(array_unique([...$this->currentIds(), ...array_map('intval', $add)]), array_map('intval', $remove)));
    }

    /**
     * @return list<int>
     */
    private function currentIds(): array
    {
        $ids = StoreSellingCategories::approved($this->tenant());
        sort($ids);

        return $ids;
    }

    private function tenant(): Tenant
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : throw new LogicException('Category change requests are made inside tenant context.');
    }
}
