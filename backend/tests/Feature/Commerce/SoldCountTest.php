<?php

use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Commerce\Enums\OrderKind;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Enums\PaymentStatus;
use App\Modules\Commerce\Events\OrderStatusChanged;
use App\Modules\Commerce\Models\Order;
use App\Modules\Commerce\Models\OrderItem;
use App\Modules\Commerce\Services\Orders\SoldCountService;
use Illuminate\Support\Str;

/*
| Decision #188: store and central sold counts follow the order status, once per transition
| (repeated events and the backfill never count twice), and go back on cancel / refund / return.
*/

beforeEach(function (): void {
    $this->store = $this->createTenant('sc-'.Str::lower(Str::random(8)));
    $this->central = Product::factory()->create(['sold_count' => 40]);
});

function soldCountOrder(StoreProduct $product, int $quantity, OrderStatus $status, array $totals = []): Order
{
    $order = Order::query()->create([
        'uuid' => (string) Str::uuid(),
        'number' => 'SC'.Str::upper(Str::random(10)),
        'checkout_group' => (string) Str::uuid(),
        'kind' => OrderKind::Catalog,
        'status' => $status,
        'payment_status' => PaymentStatus::Paid,
        'currency' => 'USD',
        'items_grand_total' => 1500 * $quantity,
        'grand_total' => 1500 * $quantity,
        'totals' => $totals,
        'placed_at' => now()->subDay(),
    ]);

    OrderItem::query()->create([
        'order_id' => $order->id,
        'line_key' => 'central:'.$product->central_product_id.':0',
        'store_product_id' => $product->id,
        'product_source' => StoreProductSource::Central,
        'product_id' => $product->central_product_id,
        'variant_key' => 0,
        'name' => 'Sold count product',
        'quantity' => $quantity,
        'cost' => 1000, 'profit_amount' => 500, 'price' => 1500, 'sub_total' => 1500 * $quantity,
        'fixed_shipping' => 0, 'discount' => 0, 'tax' => 0, 'shipping_fee' => 0, 'grand_total' => 1500 * $quantity,
    ]);

    return $order;
}

it('counts a paid order once and takes it back when it is refunded', function (): void {
    $this->store->run(function (): void {
        $product = StoreProduct::factory()->central($this->central->id)->create(['sold_count' => 0]);
        $order = soldCountOrder($product, 3, OrderStatus::Paid);
        $tenantId = (int) $this->store->id;

        OrderStatusChanged::dispatch($order, $tenantId, OrderStatus::PendingPayment, OrderStatus::Paid);
        OrderStatusChanged::dispatch($order, $tenantId, OrderStatus::PendingPayment, OrderStatus::Paid);
        OrderStatusChanged::dispatch($order, $tenantId, OrderStatus::Paid, OrderStatus::Processing);

        expect($product->fresh()->sold_count)->toBe(3);

        $order->forceFill(['status' => OrderStatus::Refunded])->save();
        OrderStatusChanged::dispatch($order, $tenantId, OrderStatus::Processing, OrderStatus::Refunded);
        OrderStatusChanged::dispatch($order, $tenantId, OrderStatus::Processing, OrderStatus::Refunded);

        expect($product->fresh()->sold_count)->toBe(0);
    });

    expect($this->central->fresh()->sold_count)->toBe(40);
});

it('adds the units to the central product across stores', function (): void {
    $this->store->run(function (): void {
        $product = StoreProduct::factory()->central($this->central->id)->create(['sold_count' => 0]);
        $order = soldCountOrder($product, 2, OrderStatus::Processing);

        expect(app(SoldCountService::class)->sync($order->id, OrderStatus::Processing))->toBeTrue()
            ->and(app(SoldCountService::class)->sync($order->id, OrderStatus::Processing))->toBeFalse();
    });

    expect($this->central->fresh()->sold_count)->toBe(42);
});

it('never counts an order awaiting payment or cancelled before payment', function (): void {
    $this->store->run(function (): void {
        $product = StoreProduct::factory()->central($this->central->id)->create(['sold_count' => 5]);
        $order = soldCountOrder($product, 4, OrderStatus::PendingPayment);

        OrderStatusChanged::dispatch($order, (int) $this->store->id, null, OrderStatus::PendingPayment);
        OrderStatusChanged::dispatch($order, (int) $this->store->id, OrderStatus::PendingPayment, OrderStatus::Cancelled);

        expect($product->fresh()->sold_count)->toBe(5);
    });
});

it('backfills existing orders once and only marks old-system orders', function (): void {
    $productId = $this->store->run(function (): int {
        $product = StoreProduct::factory()->central($this->central->id)->create(['sold_count' => 7]);
        soldCountOrder($product, 2, OrderStatus::Delivered);
        soldCountOrder($product, 1, OrderStatus::Cancelled);
        soldCountOrder($product, 5, OrderStatus::Completed, ['legacy' => true]);

        return $product->id;
    });

    $this->artisan('orders:backfill-sold-counts', ['--tenant' => [$this->store->id]])->assertSuccessful();
    $this->artisan('orders:backfill-sold-counts', ['--tenant' => [$this->store->id]])->assertSuccessful();

    $this->store->run(function () use ($productId): void {
        expect(StoreProduct::query()->find($productId)->sold_count)->toBe(9)
            ->and(Order::query()->whereNotNull('sales_counted_at')->count())->toBe(2);
    });

    expect($this->central->fresh()->sold_count)->toBe(42);
});
