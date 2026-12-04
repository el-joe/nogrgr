<?php

namespace App\Modules\Commerce\Repositories\Eloquent;

use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Commerce\Enums\ActorType;
use App\Modules\Commerce\Enums\FulfilmentStatus;
use App\Modules\Commerce\Enums\OrderKind;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Enums\PaymentStatus;
use App\Modules\Commerce\Models\Order;
use App\Modules\Commerce\Models\OrderItem;
use App\Modules\Commerce\Models\OrderStatusHistory;
use App\Modules\Commerce\Models\OrderTrackingEvent;
use App\Modules\Commerce\Repositories\Contracts\OrderRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @extends BaseRepository<Order>
 */
class OrderRepository extends BaseRepository implements OrderRepositoryContract
{
    /** Paid, not void orders (vendor "Collected" KPI). */
    private const COLLECTED_STATUSES = [OrderStatus::Paid->value, OrderStatus::Processing->value, OrderStatus::Shipped->value, OrderStatus::Delivered->value, OrderStatus::Completed->value];

    private const NUMBER_SEQUENCE = 'order';

    /** The first order of a store is ORD-10001. */
    private const NUMBER_BASE = 10000;

    protected function model(): string
    {
        return Order::class;
    }

    public function createWithItems(array $attributes, array $items): Order
    {
        /** @var Order $order */
        $order = $this->query()->create($attributes);
        $order->items()->createMany($items);

        return $order->load('items');
    }

    public function findByUuid(string $uuid): ?Order
    {
        return $this->query()->where('uuid', $uuid)->first();
    }

    public function forGroup(string $checkoutGroup): Collection
    {
        return $this->query()->where('checkout_group', $checkoutGroup)->orderBy('id')->get();
    }

    public function forCustomer(int $customerId, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $this->query()
            ->where('customer_id', $customerId)
            ->when(($filters['status'] ?? null) !== null, static fn (Builder $query) => $query->whereIn('status', (array) $filters['status']))
            ->when($search !== '', static fn (Builder $query) => $query->where(static fn (Builder $inner) => $inner
                ->where('number', 'like', '%'.$search.'%')
                ->orWhere('tracking_number', 'like', '%'.$search.'%')
                ->orWhereHas('items', static fn (Builder $items) => $items->where('name', 'like', '%'.$search.'%'))))
            ->with('items')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function countForCustomer(int $customerId): int
    {
        return $this->query()->where('customer_id', $customerId)->count();
    }

    public function countSince(DateTimeInterface $since): int
    {
        return $this->query()->where('created_at', '>=', $since)->count();
    }

    public function centralProductOrderWindows(array $centralProductIds, DateTimeInterface $recentFrom, DateTimeInterface $priorFrom): array
    {
        if ($centralProductIds === []) {
            return [];
        }

        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_source', StoreProductSource::Central->value)
            ->whereIn('order_items.product_id', $centralProductIds)
            ->whereNotIn('orders.status', [OrderStatus::PendingPayment->value, OrderStatus::Cancelled->value])
            ->where('orders.placed_at', '>=', $priorFrom)
            ->selectRaw('order_items.product_id AS product_id,'
                .' COUNT(DISTINCT CASE WHEN orders.placed_at >= ? THEN orders.id END) AS recent,'
                .' COUNT(DISTINCT CASE WHEN orders.placed_at < ? THEN orders.id END) AS prior', [$recentFrom, $recentFrom])
            ->groupBy('order_items.product_id')
            ->toBase()
            ->get();
        $windows = [];

        foreach ($rows as $row) {
            $windows[(int) $row->product_id] = ['recent' => (int) $row->recent, 'prior' => (int) $row->prior];
        }

        return $windows;
    }

    /**
     * The counter row of the store stays locked until the surrounding transaction ends, so
     * concurrent checkouts queue up and a rolled back order gives its number back (decision
     * #138). Numbers written by anything else (imports, seeders) are skipped over.
     */
    public function nextNumber(): string
    {
        $connection = $this->query()->getModel()->getConnection();

        return $connection->transaction(function () use ($connection): string {
            $counter = static fn () => $connection->table('order_sequences')->where('name', self::NUMBER_SEQUENCE);
            $last = $counter()->lockForUpdate()->value('last_number');

            // The migration writes the row; this only covers a store whose row was removed.
            if ($last === null) {
                $connection->table('order_sequences')->insertOrIgnore(['name' => self::NUMBER_SEQUENCE, 'last_number' => self::NUMBER_BASE]);
                $last = $counter()->lockForUpdate()->value('last_number');
            }

            $next = (int) $last;

            do {
                $number = 'ORD-'.str_pad((string) ++$next, 5, '0', STR_PAD_LEFT);
            } while ($this->query()->where('number', $number)->exists());

            $counter()->update(['last_number' => $next]);

            return $number;
        });
    }

    public function expiredPendingGroups(int $limit = 100): array
    {
        return $this->query()
            ->where('status', OrderStatus::PendingPayment)
            ->whereNotNull('reservation_expires_at')
            ->where('reservation_expires_at', '<', now())
            ->distinct()
            ->limit($limit)
            ->pluck('checkout_group')
            ->map(static fn (mixed $group): string => (string) $group)
            ->all();
    }

    public function recordHistory(Order $order, ?OrderStatus $from, OrderStatus $to, ActorType $actor, ?int $actorId, ?string $note): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actor,
            'actor_id' => $actorId,
            'note' => $note,
        ]);
    }

    public function recordTrackingEvent(Order $order, FulfilmentStatus $status, ActorType $actor, ?int $actorId, ?string $location, ?string $note, ?string $description = null): void
    {
        OrderTrackingEvent::query()->create([
            'order_id' => $order->id,
            'status' => $status,
            'location' => $location,
            'description' => $description,
            'note' => $note,
            'actor_type' => $actor,
            'actor_id' => $actorId,
        ]);
    }

    public function listing(array $filters): Builder
    {
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $status = OrderStatus::tryFrom((string) ($filters['status'] ?? ''));
        $payment = PaymentStatus::tryFrom((string) ($filters['payment'] ?? ''));
        $gateway = is_string($filters['gateway'] ?? null) && $filters['gateway'] !== '' ? $filters['gateway'] : null;
        $kind = is_string($filters['kind'] ?? null) && $filters['kind'] !== '' ? $filters['kind'] : null;
        $from = is_string($filters['from'] ?? null) && strtotime($filters['from']) !== false ? $filters['from'] : null;
        $to = is_string($filters['to'] ?? null) && strtotime($filters['to']) !== false ? $filters['to'] : null;

        return $this->query()
            ->withSum('items as items_quantity', 'quantity')
            ->with(['items' => static fn ($items) => $items->select(['id', 'order_id', 'name', 'image_url'])])
            ->when($status !== null, static fn (Builder $query) => $query->where('status', $status?->value))
            ->when($payment !== null, static fn (Builder $query) => $query->where('payment_status', $payment?->value))
            ->when($gateway !== null, static fn (Builder $query) => $query->where('payment_gateway', $gateway))
            ->when($kind !== null, static fn (Builder $query) => $query->where('kind', $kind))
            ->when($from !== null, static fn (Builder $query) => $query->whereDate('placed_at', '>=', (string) $from))
            ->when($to !== null, static fn (Builder $query) => $query->whereDate('placed_at', '<=', (string) $to))
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(static fn (Builder $inner) => $inner
                    ->where('number', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_email', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)
                    ->orWhere('tracking_number', 'like', $term)
                    ->orWhereHas('items', static fn (Builder $items) => $items->where('name', 'like', $term)));
            });
    }

    public function collectedUuids(): array
    {
        return array_values(array_map('strval', $this->query()->whereIn('status', self::COLLECTED_STATUSES)->where('payment_status', PaymentStatus::Paid->value)->pluck('uuid')->all()));
    }

    public function stats(): array
    {
        $paid = self::COLLECTED_STATUSES;

        return [
            'orders' => $this->query()->where('status', '!=', OrderStatus::PendingPayment->value)->count(),
            'paid' => $this->query()->where('payment_status', PaymentStatus::Paid->value)->count(),
            'processing' => $this->query()->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Processing->value])->count(),
            'collected' => (int) $this->query()->whereIn('status', $paid)->where('payment_status', PaymentStatus::Paid->value)->sum('grand_total'),
        ];
    }

    public function countAwaitingStoreFulfilment(): int
    {
        return $this->query()
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Processing->value])
            ->where('kind', OrderKind::Own->value)
            ->count();
    }

    public function findDetailed(string $uuid): ?Order
    {
        return $this->query()->where('uuid', $uuid)->with(['items', 'history', 'trackingEvents'])->first();
    }

    public function placedCountForCustomer(int $customerId): int
    {
        return $this->query()->where('customer_id', $customerId)->where('status', '!=', OrderStatus::PendingPayment->value)->count();
    }

    public function paidCursor(): LazyCollection
    {
        return $this->query()->whereNotNull('paid_at')->orderBy('paid_at')->orderBy('id')->lazyById(200);
    }

    public function claimSalesCount(int $orderId, bool $counted): bool
    {
        return $this->query()->whereKey($orderId)
            ->when($counted, static fn (Builder $query) => $query->whereNull('sales_counted_at'), static fn (Builder $query) => $query->whereNotNull('sales_counted_at'))
            ->toBase()
            ->update(['sales_counted_at' => $counted ? now() : null]) === 1;
    }

    public function salesUnits(int $orderId): array
    {
        $units = ['store' => [], 'central' => []];

        foreach (OrderItem::query()->where('order_id', $orderId)->toBase()->get(['store_product_id', 'product_source', 'product_id', 'quantity']) as $item) {
            $quantity = (int) $item->quantity;
            $units['store'][(int) $item->store_product_id] = ($units['store'][(int) $item->store_product_id] ?? 0) + $quantity;

            if ($item->product_source === StoreProductSource::Central->value && $item->product_id !== null) {
                $units['central'][(int) $item->product_id] = ($units['central'][(int) $item->product_id] ?? 0) + $quantity;
            }
        }

        return $units;
    }

    public function salesCountDrift(): LazyCollection
    {
        $sold = array_values(array_map(static fn (OrderStatus $status): string => $status->value, array_filter(OrderStatus::cases(), static fn (OrderStatus $status): bool => $status->countsAsSale())));

        return $this->query()
            ->where(static fn (Builder $query) => $query
                ->where(static fn (Builder $query) => $query->whereIn('status', $sold)->whereNull('sales_counted_at'))
                ->orWhere(static fn (Builder $query) => $query->whereNotIn('status', $sold)->whereNotNull('sales_counted_at')))
            ->orderBy('id')
            ->select(['id', 'status', 'totals', 'sales_counted_at'])
            ->lazyById(200);
    }
}
