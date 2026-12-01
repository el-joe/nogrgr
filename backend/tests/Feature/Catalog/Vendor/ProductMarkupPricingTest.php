<?php

use App\Modules\Catalog\DTOs\Vendor\MarkupData;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Commerce\Enums\ProfitType;
use App\Modules\Commerce\Pricing\OrderComposer;
use App\Modules\Commerce\Pricing\OrderLineInput;
use App\Modules\Commerce\Pricing\UnitPricing;
use App\Modules\Shipping\DTOs\ShippingQuote;
use App\Shared\Money\Money;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| Vendor markup → order (ORDER_FORMULAS.md §1–2): every price-list row the vendor sees is
| the Commerce\Pricing unit price, and an order of that row keeps
| platform_profit + vendor_profit = order_grand_total (platform = cost + fixed shipping,
| vendor = markup).
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore();
    $this->central = Product::factory()->create([
        'base_price' => Money::of('19.99'),
        'fixed_shipping_costs' => [(string) $this->sa->id => 150, (string) $this->ae->id => 0],
    ]);
    $this->product = storeProduct($this->tenant, $this->central->id);
});

dataset('markups', [
    'percentage 45 %' => [ProfitType::Percentage, 45.0],
    'percentage 33.333 %' => [ProfitType::Percentage, 33.333],
    'fixed 7.25' => [ProfitType::Fixed, 7.25],
    'no markup' => [ProfitType::Fixed, 0.0],
]);

it('prices every vendor row with Commerce\Pricing and keeps the order invariant', function (ProfitType $type, float $value): void {
    $rows = $this->tenant->run(function () use ($type, $value): array {
        $pricing = app(StoreProductPricingService::class);
        $pricing->applyMarkup($this->product->fresh(), new MarkupData($type, $value));

        return $pricing->table($this->product->fresh());
    });

    expect($rows)->toHaveCount(2);

    foreach ($rows as $row) {
        $unit = UnitPricing::unitPrice($row->cost, $row->rule, $row->shipping);

        expect($unit->displayPrice()->minor)->toBe($row->price->minor)
            ->and($row->price->minor)->toBe($row->cost->minor + $row->profit->minor + $row->shipping->minor);

        foreach ([1, 3] as $quantity) {
            $order = OrderComposer::composeWithQuote([OrderLineInput::catalog('line', $unit, $quantity)], new ShippingQuote(true, Money::zero(), 0));

            expect($order->platformProfit()->add($order->vendorProfit())->minor)->toBe($order->grandTotal()->minor)
                ->and($order->vendorProfit()->minor)->toBe($row->profit->minor * $quantity)
                ->and($order->platformProfit()->minor)->toBe($row->cost->minor * $quantity + $row->shipping->minor);
        }
    }
})->with('markups');
