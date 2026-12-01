<?php

use App\Modules\Affiliates\Enums\RateType;
use App\Modules\Affiliates\Models\AffiliatePromoCode;
use App\Modules\Billing\Enums\BillingTerm;
use App\Modules\Billing\Models\PaymentLog;
use App\Modules\Identity\Models\Affiliate;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Platform\Models\VendorRegistration;
use App\Modules\Platform\Services\RegistrationFlowService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/SignUpHelpers.php';

/*
| B-REG (decision #160): affiliate promo code on the paid sign-up payment step (WEB-016c):
| apply / remove, the validation rules, the USD minor-unit discount, the re-validation
| right before the charge and the discounted checkout amount.
*/

beforeEach(function (): void {
    Notification::fake();
});

function couponRegistration(): VendorRegistration
{
    signUpAndChoose(paidPlan(), 'paid')->assertRedirect(route('central.register.payment'));

    return VendorRegistration::query()->sole();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function promoCode(array $attributes = [], ?Affiliate $affiliate = null): AffiliatePromoCode
{
    return AffiliatePromoCode::query()->create(array_merge([
        'affiliate_id' => ($affiliate ?? Affiliate::factory()->create())->id,
        'code' => 'SARA15',
        'discount_type' => RateType::Percentage,
        'discount_value' => 1500,
        'ends_at' => now()->addMonth(),
        'is_active' => true,
    ], $attributes));
}

it('applies a valid code and stores the discount in USD minor units', function (): void {
    promoCode();
    $registration = couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => ' sara15 '])
        ->assertRedirect(route('central.register.payment'))
        ->assertSessionHas('success');

    $registration->refresh();
    expect($registration->couponCode())->toBe('SARA15')
        ->and($registration->couponDiscountMinor())->toBe(1485);

    $this->get(route('central.register.payment'))
        ->assertOk()
        ->assertSee('data-coupon-line', false)
        ->assertSee('−$14.85')
        ->assertSee('$84.15')
        ->assertSee(__('platform::signup.payment.coupon.first_only'));
});

it('caps a fixed discount at the plan price', function (): void {
    promoCode(['code' => 'BIG', 'discount_type' => RateType::Fixed, 'discount_value' => 50000]);
    $registration = couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => 'BIG'])->assertSessionHasNoErrors();

    expect($registration->fresh()->couponDiscountMinor())->toBe(9900);
});

it('computes the quote like the invoice: discount before tax, full price after the first term', function (): void {
    config(['billing.tax_rate_bp' => 1500]);
    $quote = app(RegistrationFlowService::class)->quote(paidPlan(), BillingTerm::Monthly, 1485, 'SARA15');

    expect($quote->subtotal->minor)->toBe(9900)
        ->and($quote->discount?->minor)->toBe(1485)
        ->and($quote->tax->minor)->toBe(1262)
        ->and($quote->total->minor)->toBe(9677)
        ->and($quote->recurringTotal()->minor)->toBe(11385)
        ->and($quote->couponCode)->toBe('SARA15');
});

it('refuses expired, inactive, used-up and unknown codes', function (array $attributes, string $code): void {
    promoCode($attributes);
    $registration = couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => $code])
        ->assertSessionHasErrors(['coupon' => __('affiliates::admin.errors.promo_invalid')]);

    expect($registration->fresh()->couponCode())->toBeNull();
})->with([
    'expired' => [['ends_at' => now()->subDay()], 'SARA15'],
    'inactive' => [['is_active' => false], 'SARA15'],
    'used up' => [['max_uses' => 2, 'uses' => 2], 'SARA15'],
    'unknown' => [[], 'NOPE10'],
]);

it('refuses a code whose affiliate is suspended', function (): void {
    promoCode(affiliate: Affiliate::factory()->suspended()->create());
    couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15'])->assertSessionHasErrors('coupon');
});

it('refuses a code below its minimum spend', function (): void {
    promoCode(['min_spend' => 10000]);
    couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15'])
        ->assertSessionHasErrors(['coupon' => __('affiliates::admin.errors.promo_min_spend', ['amount' => '$100.00'])]);
});

it('refuses the affiliate\'s own code', function (): void {
    promoCode(affiliate: Affiliate::factory()->create(['email' => 'founder@example.com']));
    couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15'])
        ->assertSessionHasErrors(['coupon' => __('affiliates::admin.errors.promo_own')]);
});

it('validates the code format', function (): void {
    couponRegistration();

    $this->post(route('central.register.payment.coupon'), ['coupon' => ''])->assertSessionHasErrors('coupon');
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'bad code!'])->assertSessionHasErrors('coupon');
});

it('removes the code', function (): void {
    promoCode();
    $registration = couponRegistration();
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15']);

    $this->delete(route('central.register.payment.coupon.remove'))->assertRedirect(route('central.register.payment'));

    expect($registration->fresh()->couponCode())->toBeNull()
        ->and($registration->fresh()->couponDiscountMinor())->toBe(0);
});

it('redirects visitors without a registration', function (): void {
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15'])->assertRedirect(route('central.register'));
    $this->delete(route('central.register.payment.coupon.remove'))->assertRedirect(route('central.register'));
});

it('drops a code that expired before the charge and does not start the payment', function (): void {
    registrationGateway(PaymentGatewayCode::Stripe);
    Http::fake();
    $promo = promoCode();
    $registration = couponRegistration();
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15']);
    $promo->forceFill(['ends_at' => now()->subMinute()])->save();

    $this->post(route('central.register.payment.store'), ['gateway' => 'stripe'])
        ->assertRedirect(route('central.register.payment'))
        ->assertSessionHas('error', __('platform::signup.errors.coupon_changed'));

    expect($registration->fresh()->couponCode())->toBeNull()
        ->and(PaymentLog::query()->withoutGlobalScopes()->count())->toBe(0);
    Http::assertNothingSent();
});

it('charges the discounted amount and keeps the code for the partner attribution', function (): void {
    registrationGateway(PaymentGatewayCode::Stripe);
    Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => Http::response(['id' => 'cs_test_c', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_c'])]);
    promoCode();
    $registration = couponRegistration();
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15']);

    $this->post(route('central.register.payment.store'), ['gateway' => 'stripe'])->assertRedirect();

    $log = PaymentLog::query()->withoutGlobalScopes()->sole();
    expect($log->amount_minor)->toBe(8415)
        ->and(($log->payload ?? [])['coupon'] ?? null)->toBe('SARA15')
        ->and($registration->fresh()->meta['affiliate_promo_code'])->toBe('SARA15');
});

it('drops the code when the visitor changes plan', function (): void {
    promoCode();
    $registration = couponRegistration();
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15']);

    $this->post(route('central.register.plan.store'), ['plan_id' => paidPlan()->id, 'term' => 'yearly', 'choice' => 'paid']);

    expect($registration->fresh()->couponCode())->toBeNull();
});
