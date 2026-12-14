<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Repositories\Contracts\ProductBadgeRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyReader;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\DTOs\Catalog\ProductCardData;

/**
 * Product badges on the storefront (decision #74 / #79 / #173): the active central badges that
 * hold sellable products, each with its products in the store's badge order (the store's
 * own placements by their drag order, then the inherited platform ones in platform order,
 * StoreTaxonomyReader::badgeMembers()), and badge names for the card tags. Membership is the
 * shopping country's: the product index already resolved each product's badges for it
 * (a badge's country list when it has one, else its default list).
 */
class BadgeShelves
{
    /**
     * @var array<int, ProductBadge>|null
     */
    private ?array $badges = null;

    /** @var array<string, list<int>> */
    private array $typeIds = [];

    public function __construct(
        private readonly ProductBadgeRepositoryContract $repository,
        private readonly StoreTaxonomyReader $taxonomy,
        private readonly ProductIndex $index,
        private readonly ProductCards $cards,
    ) {}

    /**
     * @return list<array{id: int, name: string, cards: list<ProductCardData>}>
     */
    public function shelves(int $limit = 12): array
    {
        $shelves = [];

        foreach ($this->badges() as $badge) {
            $entries = $this->entries($badge, $limit);

            if ($entries !== []) {
                $shelves[] = ['id' => $badge->id, 'name' => (string) $badge->name, 'cards' => $this->cards->make($entries)];
            }
        }

        return $shelves;
    }

    /**
     * Sellable products of a badge in badge order.
     *
     * @return list<IndexEntry>
     */
    public function entries(ProductBadge $badge, int $limit = 12): array
    {
        return array_values($this->index->entriesFor(array_slice($this->memberIds($badge), 0, $limit)));
    }

    /**
     * Store product ids of the active badge list of a type, in badge order (manual picks or the
     * auto-filled list); [] when the badge is off or empty.
     *
     * @return list<int>
     */
    public function typeIds(BadgeType $type): array
    {
        return $this->typeIds[$type->value] ??= (function () use ($type): array {
            foreach ($this->badges() as $badge) {
                if ($badge->type === $type) {
                    return $this->memberIds($badge);
                }
            }

            return [];
        })();
    }

    /**
     * @return list<IndexEntry>
     */
    public function typeEntries(BadgeType $type, int $limit): array
    {
        return array_values($this->index->entriesFor(array_slice($this->typeIds($type), 0, $limit)));
    }

    /**
     * @return list<int>
     */
    public function bestSellingIds(): array
    {
        return $this->typeIds(BadgeType::BestSelling);
    }

    /**
     * Sellable members of a badge in the shopping country: the store's own placements (store
     * order), then the inherited ones in the platform's order.
     *
     * @return list<int>
     */
    private function memberIds(ProductBadge $badge): array
    {
        $members = $this->taxonomy->badgeMembers($badge);
        $entries = $this->index->entriesFor([...$members['store'], ...$members['admin']]);
        $onBadge = static fn (int $id): bool => isset($entries[$id]) && in_array($badge->id, $entries[$id]->badgeIds, true);
        // Store placements apply in every country and the taxonomy snapshot is fresh after each change:
        // only sellability is checked, so a vendor's add / remove shows before the queued reindex of the card.
        $store = array_values(array_filter($members['store'], static fn (int $id): bool => isset($entries[$id])));
        $admin = array_values(array_filter($members['admin'], $onBadge));
        $order = array_flip($admin);
        usort($admin, static fn (int $a, int $b): int => [$entries[$a]->badgePositions[$badge->id] ?? PHP_INT_MAX, $order[$a]] <=> [$entries[$b]->badgePositions[$badge->id] ?? PHP_INT_MAX, $order[$b]]);

        return array_values(array_unique([...$store, ...$admin]));
    }

    /**
     * The badge a product card shows: of the product's badges, the first active one in the
     * platform's badge order (null = none). The badge rows are read once per request.
     *
     * @param  list<int>  $badgeIds
     */
    public function forProduct(array $badgeIds): ?ProductBadge
    {
        if ($badgeIds === []) {
            return null;
        }

        $wanted = array_flip($badgeIds);

        foreach ($this->badges() as $id => $badge) {
            if (isset($wanted[$id])) {
                return $badge;
            }
        }

        return null;
    }

    /**
     * @return array<int, ProductBadge>
     */
    private function badges(): array
    {
        return $this->badges ??= $this->repository->allOrdered()
            ->filter(static fn (ProductBadge $badge): bool => $badge->is_active)
            ->keyBy('id')
            ->all();
    }
}
