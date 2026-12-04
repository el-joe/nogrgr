<?php

namespace App\Modules\Commerce\Repositories\Contracts;

use App\Modules\Commerce\Enums\ActorType;
use App\Modules\Commerce\Enums\FulfilmentStatus;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Models\Order;
use App\Shared\Repositories\Contracts\RepositoryContract;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @extends RepositoryContract<Order>
 */
interface OrderRepositoryContract extends RepositoryContract
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    public function createWithItems(array $attributes, array $items): Order;

    public function findByUuid(string $uuid): ?Order;

    /**
     * @return Collection<int, Order>
     */
    public function forGroup(string $checkoutGroup): Collection;

    /**
     * @param  array{status?: string|list<string>|null, search?: string|null}  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function forCustomer(int $customerId, array $filters, int $perPage = 15): LengthAwarePaginator;

    public function countForCustomer(int $customerId): int;

    /**
     * Orders of the current store created at or after $since (plan "orders per month").
     */
    public function countSince(DateTimeInterface $since): int;

    /**
     * Today's chances sales velocity: per central product id, the store's booked orders
     * (not awaiting payment, not cancelled) containing it, by placed_at, in [$recentFrom, now]
     * ("recent") and in [$priorFrom, $recentFrom) ("prior").
     *
     * @param  list<int>  $centralProductIds
     * @return array<int, array{recent: int, prior: int}>
     */
    public function centralProductOrderWindows(array $centralProductIds, DateTimeInterface $recentFrom, DateTimeInterface $priorFrom): array;

    public function nextNumber(): string;

    /**
     * Groups whose unpaid orders passed their reservation deadline.
     *
     * @return list<string>
     */
    public function expiredPendingGroups(int $limit = 100): array;

    public function recordHistory(Order $order, ?OrderStatus $from, OrderStatus $to, ActorType $actor, ?int $actorId, ?string $note): void;

    public function recordTrackingEvent(Order $order, FulfilmentStatus $status, ActorType $actor, ?int $actorId, ?string $location, ?string $note, ?string $description = null): void;

    /**
     * Vendor order list (VEN-020): search number / customer / item, status, payment, gateway, dates.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Order>
     */
    public function listing(array $filters): Builder;

    /**
     * KPIs of the vendor order list.
     *
     * @return array{orders: int, paid: int, processing: int, collected: int}
     */
    public function stats(): array;

    /**
     * Own-products orders (merchant fulfilled) that are paid / processing and not shipped
     * yet: the vendor "All orders" sidebar badge (tenant context).
     */
    public function countAwaitingStoreFulfilment(): int;

    /**
     * Order with items, history and tracking events.
     */
    public function findDetailed(string $uuid): ?Order;

    /**
     * Uuids of the paid, not void orders counted as "collected" (vendor KPI).
     *
     * @return list<string>
     */
    public function collectedUuids(): array;

    /**
     * Orders of the store placed by a customer (for "nth order" hints).
     */
    public function placedCountForCustomer(int $customerId): int;

    /**
     * Every order of the store that was ever paid (paid_at set, whatever its status now),
     * oldest payment first — the ledger back-fill source.
     *
     * @return LazyCollection<int, Order>
     */
    public function paidCursor(): LazyCollection;

    /**
     * Atomically marks the order's units as counted (true) or no longer counted (false) in the
     * sold counts; false when it already was (decision #190, idempotent sold_count).
     */
    public function claimSalesCount(int $orderId, bool $counted): bool;

    /**
     * Units of an order per product: store product id => units, and central product id => units
     * of its central lines.
     *
     * @return array{store: array<int, int>, central: array<int, int>}
     */
    public function salesUnits(int $orderId): array;

    /**
     * Ids of the orders whose sold-count state differs from their status (backfill), with their status.
     *
     * @return LazyCollection<int, Order>
     */
    public function salesCountDrift(): LazyCollection;
}
