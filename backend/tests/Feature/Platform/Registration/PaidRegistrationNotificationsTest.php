<?php

use App\Modules\Affiliates\Enums\RateType;
use App\Modules\Affiliates\Models\AffiliatePromoCode;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\SubscriptionActivated;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentLog;
use App\Modules\Identity\Enums\Guard;
use App\Modules\Identity\Models\Affiliate;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Platform\DTOs\RegistrationStoreData;
use App\Modules\Platform\Models\VendorRegistration;
use App\Modules\Platform\Services\TenantProvisioningService;
use App\Modules\Platform\Services\VendorRegistrationService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/SignUpHelpers.php';
require_once __DIR__.'/../Vendors/VendorHelpers.php';

/*
| B-REG (decision #160): a paid registration with an affiliate promo code, provisioned
| end to end — the discounted invoice is settled by the payment, the "subscription
| activated" / invoice events (tenant + admin mails) fire exactly once even when the job
| runs again, the store is launch-pending and gets the default store roles.
*/

it('provisions a paid, discounted registration once with its invoice, events and default roles', function (): void {
    cleanUpProvisionedTenants();
    Queue::fake();
    Notification::fake();
    registrationGateway(PaymentGatewayCode::Stripe);
    Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => function (HttpRequest $request) {
        return $request->method() === 'POST'
            ? Http::response(['id' => 'cs_test_d', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_d'])
            : Http::response(['id' => 'cs_test_d', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_d', 'amount_total' => 8415, 'currency' => 'usd']);
    }]);
    AffiliatePromoCode::query()->create(['affiliate_id' => Affiliate::factory()->create()->id, 'code' => 'SARA15', 'discount_type' => RateType::Percentage, 'discount_value' => 1500, 'ends_at' => now()->addMonth()]);

    signUpAndChoose(paidPlan(), 'paid');
    $registration = VendorRegistration::query()->sole();
    $this->post(route('central.register.payment.coupon'), ['coupon' => 'SARA15'])->assertSessionHasNoErrors();
    $this->post(route('central.register.payment.store'), ['gateway' => 'stripe'])->assertRedirect();
    $log = PaymentLog::query()->withoutGlobalScopes()->sole();
    $this->get(URL::temporarySignedRoute('central.register.payment.success', now()->addHour(), ['registration' => $registration->id, 'payment' => $log->id]))->assertOk();

    $registration->refresh();
    $registration->forceFill(['owner_name' => 'Mona Ali', 'password' => 'secret-pass-123', 'meta' => [...$registration->meta, 'account_type' => 'company']])->save();
    $tenant = app(VendorRegistrationService::class)->complete($registration, new RegistrationStoreData('Mona Shop', 'mona-'.Str::lower(Str::random(6))));

    Event::fake([SubscriptionActivated::class, InvoiceIssued::class, InvoicePaid::class]);
    app(TenantProvisioningService::class)->run($tenant->fresh());
    app(TenantProvisioningService::class)->run($tenant->fresh());

    $invoice = Invoice::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole();

    expect($log->fresh()->amount_minor)->toBe(8415)
        ->and($invoice->subtotal_minor)->toBe(8415)
        ->and($invoice->total_minor)->toBe($log->fresh()->amount_minor)
        ->and($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($tenant->fresh()->isLaunchPending())->toBeTrue();

    Event::assertDispatchedTimes(SubscriptionActivated::class, 1);
    Event::assertDispatchedTimes(InvoiceIssued::class, 1);
    Event::assertDispatchedTimes(InvoicePaid::class, 1);

    $roles = $tenant->fresh()->run(fn (): array => Role::query()->where('guard_name', Guard::Vendor->value)->pluck('name')->all());
    expect($roles)->toContain('owner', 'Manager', 'Support');
});
