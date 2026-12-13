<?php

namespace App\Modules\Storefront\Jobs;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Support\ProductIndexQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Finds which store products a change touches and queues their reindex chunks (decision #224):
 * a central product / stock edit (stores selling it), a flash sale (its products and the
 * products it priced), a renamed variation option, or a store-wide change (markup, selling
 * countries, badges, labels, shipping costs: every product of the store, as a batch of
 * chunks). Does no pricing itself; delayed a few seconds so bursts of edits run once.
 */
class FanOutProductReindex implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    /**
     * @param  list<int>|null  $tenantIds  null = every active store
     * @param  list<int>  $centralProductIds
     */
    public function __construct(
        public readonly ?array $tenantIds,
        public readonly bool $wholeStore = false,
        public readonly array $centralProductIds = [],
        public readonly ?string $flashKey = null,
        public readonly ?int $attributeId = null,
    ) {
        $this->onQueue(ProductIndexQueue::QUEUE);
    }

    public function uniqueId(): string
    {
        return md5(json_encode([$this->tenantIds, $this->wholeStore, $this->centralProductIds, $this->flashKey, $this->attributeId]) ?: '');
    }

    public function handle(): void
    {
        Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->when($this->tenantIds !== null, fn ($query) => $query->whereKey($this->tenantIds))
            ->orderBy('id')
            ->each(function (Tenant $tenant): void {
                try {
                    $tenant->run(fn () => $this->queueFor((int) $tenant->getTenantKey()));
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
    }

    private function queueFor(int $tenantId): void
    {
        $catalog = app(StorefrontCatalogRepositoryContract::class);

        if ($this->wholeStore) {
            $catalog->eachActiveIdChunk(ProductIndexer::CHUNK * 20, static fn (array $ids) => ProductIndexQueue::dispatch($tenantId, $ids));

            return;
        }

        $rows = app(ProductIndexRepositoryContract::class);
        $ids = [
            ...$catalog->idsForCentral($this->centralProductIds),
            ...($this->flashKey !== null ? $rows->idsWithFlashKey($this->flashKey) : []),
            ...($this->attributeId !== null ? $rows->idsWithAttribute($this->attributeId) : []),
        ];

        ProductIndexQueue::dispatch($tenantId, $ids);
    }
}
