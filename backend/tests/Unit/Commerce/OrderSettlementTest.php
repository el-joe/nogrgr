<?php

use App\Modules\Commerce\Enums\CollectedBy;
use App\Modules\Commerce\Enums\FulfilmentStatus;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Enums\PaymentSource;
use App\Modules\Commerce\Enums\PaymentStatus;
use App\Modules\Commerce\Pricing\OrderSettlement;
use App\Modules\Commerce\Pricing\RefundCalculator;
use App\Modules\Commerce\Pricing\SettlementFigures;
use App\Shared\Money\Money;

/*
| Settlement figures (ORDER_FORMULAS.md §3) on the Store API golden cart: grand 63.80,
| platform 54.20, vendor 9.60.
*/

function settlement(int $refunded = 0, int $paid = 0, CollectedBy $by = CollectedBy::Vendor, bool $void = false): SettlementFigures
{
    return OrderSettlement::figures(Money::of('63.80'), Money::of('54.20'), Money::of('9.60'), Money::ofMinor($refunded), Money::ofMinor($paid), $by, $void);
}

it('owes the platform its share on vendor-collected orders, less paid settlements', function (): void {
    expect(settlement()->owedToPlatform->minor)->toBe(5420)
        ->and(settlement()->owedToVendor->minor)->toBe(0)
        ->and(settlement(paid: 2000)->owedToPlatform->minor)->toBe(3420)
        ->and(settlement(paid: 6000)->owedToPlatform->minor)->toBe(0)
        ->and(settlement()->vendorPercent)->toBe(15)
        ->and(settlement()->platformPercent)->toBe(85);
});

it('owes the store its share on platform-collected orders', function (): void {
    $figures = settlement(by: CollectedBy::Platform);

    expect($figures->owedToVendor->minor)->toBe(960)
        ->and($figures->owedToPlatform->minor)->toBe(0);
});

it('makes the store owe the shortfall when refunds exceed its share on a platform-collected order (QA-P5-011)', function (): void {
    $figures = settlement(refunded: 3000, by: CollectedBy::Platform);

    expect($figures->vendorShare->minor)->toBe(-2040)
        ->and($figures->owedToVendor->minor)->toBe(0)
        ->and($figures->owedToPlatform->minor)->toBe(2040)
        ->and(settlement(refunded: 3000, paid: 1000, by: CollectedBy::Platform)->owedToPlatform->minor)->toBe(1040);
});

it('lets a partial refund lower only the store share and voids a full refund', function (): void {
    expect(settlement(refunded: 500)->vendorShare->minor)->toBe(460)
        ->and(settlement(refunded: 500)->platformShare->minor)->toBe(5420)
        ->and(settlement(refunded: 6380)->void)->toBeTrue()
        ->and(settlement(refunded: 6380)->owedToPlatform->minor)->toBe(0)
        ->and(settlement(void: true)->platformShare->minor)->toBe(0);
});

it('splits the amount due into shipping first and product cost', function (): void {
    $split = OrderSettlement::breakdown(Money::of('54.20'), Money::of('5.00'));
    $small = OrderSettlement::breakdown(Money::of('3.00'), Money::of('5.00'));

    expect($split['shipping']->minor)->toBe(500)->and($split['product']->minor)->toBe(4920)
        ->and($small['shipping']->minor)->toBe(300)->and($small['product']->minor)->toBe(0);
});

it('collects online platform payments for the platform, everything else for the store', function (): void {
    expect(CollectedBy::forOrder(PaymentSource::Central, PaymentStatus::Paid))->toBe(CollectedBy::Platform)
        ->and(CollectedBy::forOrder(PaymentSource::Tenant, PaymentStatus::Paid))->toBe(CollectedBy::Vendor)
        ->and(CollectedBy::forOrder(null, PaymentStatus::CashOnDelivery))->toBe(CollectedBy::Vendor);
});

it('walks the shipping steps and maps them to order statuses', function (): void {
    expect(FulfilmentStatus::Pending->canTransitionTo(FulfilmentStatus::InTransit))->toBeTrue()
        ->and(FulfilmentStatus::Delivered->transitions())->toBe([])
        ->and(FulfilmentStatus::Delayed->canTransitionTo(FulfilmentStatus::Delivered))->toBeTrue()
        ->and(FulfilmentStatus::Pending->canTransitionTo(FulfilmentStatus::Delivered))->toBeFalse()
        ->and(FulfilmentStatus::InTransit->orderStatus())->toBe(OrderStatus::Shipped)
        ->and(FulfilmentStatus::Packed->orderStatus())->toBe(OrderStatus::Processing)
        ->and(FulfilmentStatus::valuesForTab('in_transit'))->toBe(['in_transit', 'out_for_delivery']);
});

it('shows the split percentages only while the amounts are still the checkout split', function (): void {
    // QA ORD-10012: 6.04 paid, platform 5.93, store 0.11, 1.04 refunded and restocked.
    $partial = OrderSettlement::figures(Money::of('6.04'), Money::of('5.93'), Money::of('0.11'), Money::of('1.04'), Money::zero(), CollectedBy::Vendor, false);

    expect($partial->vendorShare->toDecimal())->toBe('-0.93')
        ->and($partial->platformShare->toDecimal())->toBe('5.93')
        ->and($partial->showsPercentages())->toBeFalse()
        ->and(settlement()->showsPercentages())->toBeTrue()
        ->and(settlement(void: true)->showsPercentages())->toBeFalse()
        ->and(RefundCalculator::isPartiallyRefunded(Money::of('6.04'), Money::of('1.04')))->toBeTrue()
        ->and(RefundCalculator::isPartiallyRefunded(Money::of('6.04'), Money::of('6.04')))->toBeFalse()
        ->and(RefundCalculator::isPartiallyRefunded(Money::of('6.04'), Money::zero()))->toBeFalse();
});

it('charges the gateway fee on top of the amount due and never without a due (decision #178)', function (): void {
    $charge = OrderSettlement::charge(Money::of('437.00'), Money::of('12.97'));

    expect($charge['due']->toDecimal())->toBe('437.00')
        ->and($charge['fee']->toDecimal())->toBe('12.97')
        ->and($charge['total']->toDecimal())->toBe('449.97')
        ->and(OrderSettlement::charge(Money::of('54.20'), Money::zero())['total']->toDecimal())->toBe('54.20')
        ->and(OrderSettlement::charge(Money::zero(), Money::of('0.30'))['total']->isZero())->toBeTrue()
        ->and(OrderSettlement::charge(Money::of('10.00'), Money::of('-1.00'))['fee']->isZero())->toBeTrue();
});
