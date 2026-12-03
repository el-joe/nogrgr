<?php

use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Localization\Models\Currency;
use App\Modules\Storefront\Services\Checkout\StorefrontCart;
use App\Modules\Storefront\Services\StorefrontContext;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Checkout page, its fragment and the pay page (sf-checkout, SF-ECO-023 / 023b).
*/

function checkoutShop(): object
{
    $shop = shopSetup();
    shopGateway($shop->tenant);
    $shop->customer = shopCustomer($shop);

    return $shop;
}

it('sends guests to the account login with a redirect back to checkout', function (): void {
    $shop = shopSetup();

    $this->get($this->tenantUrl($shop->tenant, '/checkout'))
        ->assertRedirectContains('/account/login')
        ->assertRedirectContains('redirect=%2Fcheckout');
});

it('sends a signed-in customer with an empty cart back to the cart', function (): void {
    $shop = checkoutShop();

    $this->actingAsCustomer($shop->customer, $shop->tenant)
        ->get($this->tenantUrl($shop->tenant, '/checkout'))
        ->assertRedirectContains('/cart');
});

it('renders the checkout with addresses, summary, payment methods and the pay total', function (): void {
    $shop = checkoutShop();
    $this->actingAsCustomer($shop->customer, $shop->tenant);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])->assertCreated();

    $html = $this->get($this->tenantUrl($shop->tenant, '/checkout'))
        ->assertOk()
        ->assertSee('data-checkout-address', false)
        ->assertSee('data-checkout-summary', false)
        ->assertSee('Payment details')
        ->assertSee('name="payment_choice"', false)
        ->assertSee('Pay $63.80')
        ->getContent();

    // Nothing pre-selected (spec 08); Stripe = inline card panel (decision #78 b), hidden
    // until chosen; only the publishable key is on the page and Stripe.js is not loaded yet.
    expect($html)->not->toContain('data-gateway-radio checked')
        ->and($html)->toContain('value="stripe"')
        ->and($html)->toContain('id="inline-card-form"')
        ->and($html)->toContain('data-publishable-key="pk_central"')
        ->and($html)->not->toContain('sk_central')
        ->and($html)->not->toContain('js.stripe.com');
});

it('re-prices the summary for the chosen address through the fragment', function (): void {
    $shop = checkoutShop();
    $this->actingAsCustomer($shop->customer, $shop->tenant);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])->assertCreated();
    $aeAddress = $shop->tenant->run(fn () => CustomerAddress::factory()->create(['customer_id' => $shop->customer->id, 'country_id' => $shop->ae->id])->id);

    $this->getJson($this->tenantUrl($shop->tenant, '/checkout/fragment'))
        ->assertOk()
        ->assertJsonPath('data.shipping.state', 'ok')
        ->assertJsonPath('data.block', null)
        ->assertJsonPath('data.pay_total', '$63.80');

    // AE has no shipping rule: the info box says shipping is unavailable and paying is blocked.
    $this->getJson($this->tenantUrl($shop->tenant, '/checkout/fragment?shipping_address_id='.$aeAddress))
        ->assertOk()
        ->assertJsonPath('data.shipping.state', 'unavailable')
        ->assertJsonPath('data.block', 'shipping_unavailable');
});

it('shows "this store can\'t take payments" when the store has no gateway (decision #212)', function (): void {
    $shop = shopSetup();
    $customer = shopCustomer($shop);
    $this->actingAsCustomer($customer, $shop->tenant);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->own->id, 'quantity' => 1])->assertCreated();

    $this->get($this->tenantUrl($shop->tenant, '/checkout'))
        ->assertOk()
        ->assertSee(e(__('commerce::checkout.blocks.no_gateway')), false);
});

it('opens the pay page of a placed order and the redirect page for a redirect gateway', function (): void {
    $shop = checkoutShop();
    shopGateway($shop->tenant, PaymentGatewayCode::Paypal);
    $placed = shopPlaceOrder($shop, $shop->customer, [$shop->catalog->id => 1]);

    $this->actingAsCustomer($shop->customer, $shop->tenant)
        ->get($this->tenantUrl($shop->tenant, '/checkout/pay/'.$placed['payment_order']))
        ->assertOk()
        ->assertSee('data-payment-page', false)
        ->assertSee('Payment details');

    $this->get($this->tenantUrl($shop->tenant, '/checkout/pay/'.$placed['payment_order'].'?gateway=paypal'))
        ->assertOk()
        ->assertSee('data-payment-redirect', false)
        ->assertSee('Redirecting to secure payment...');

    // Stripe pays on the pay page itself with the inline card, preselected.
    $this->get($this->tenantUrl($shop->tenant, '/checkout/pay/'.$placed['payment_order'].'?gateway=stripe'))
        ->assertOk()
        ->assertSee('data-payment-page', false)
        ->assertSee('data-preselect-gateway', false)
        ->assertSee('id="inline-card-form"', false)
        ->assertDontSee('data-payment-redirect', false);
});

it('hides another customer\'s order behind a 404', function (): void {
    $shop = checkoutShop();
    $placed = shopPlaceOrder($shop, $shop->customer, [$shop->catalog->id => 1]);
    $other = shopCustomer($shop);

    $this->actingAsCustomer($other, $shop->tenant)
        ->get($this->tenantUrl($shop->tenant, '/checkout/pay/'.$placed['payment_order']))
        ->assertNotFound();
});

it('shows the display-currency total for reference and the USD charge line (decision #87)', function (): void {
    $shop = checkoutShop();
    Currency::query()->updateOrCreate(['code' => 'SAR'], ['name' => ['en' => 'Saudi Riyal', 'ar' => 'ريال سعودي'], 'symbol' => 'SAR', 'decimals' => 2, 'rate' => '3.750000', 'is_active' => true, 'is_base' => false, 'rate_synced_at' => now()]);
    $this->actingAsCustomer($shop->customer, $shop->tenant);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])->assertCreated();

    $this->withSession([StorefrontContext::CURRENCY_SESSION_KEY => 'SAR'])
        ->get($this->tenantUrl($shop->tenant, '/checkout'))
        ->assertOk()
        ->assertSee('239.25')
        ->assertSee('You will be charged $63.80 USD.');

    $placed = shopPlaceOrder($shop, $shop->customer, [$shop->catalog->id => 1]);
    $this->withSession([StorefrontContext::CURRENCY_SESSION_KEY => 'SAR'])
        ->get($this->tenantUrl($shop->tenant, '/checkout/pay/'.$placed['payment_order']))
        ->assertOk()
        ->assertSee('You will be charged $', false);

    // Shopping in USD (no display conversion): no extra line.
    expect(StorefrontCart::usdCharge(['amount' => 6380, 'currency' => 'USD', 'formatted' => '$63.80', 'display' => null]))->toBeNull()
        ->and(StorefrontCart::usdCharge(['amount' => 6380, 'currency' => 'USD', 'formatted' => '$63.80', 'display' => ['currency' => 'SAR', 'amount' => 239.25, 'formatted' => 'SAR 239.25']]))->toContain('$63.80 USD');
});

it('prices the checkout for the address country and makes it the delivery country (#198)', function (): void {
    $shop = checkoutShop();
    $this->actingAsCustomer($shop->customer, $shop->tenant);
    // Header switcher AE (no fixed shipping, no zone); the default address is in SA.
    $this->withSession([StorefrontContext::COUNTRY_SESSION_KEY => $shop->ae->id]);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])
        ->assertCreated()
        ->assertJsonPath('data.totals.items_total.amount', 5760);

    // SA fixed shipping 1.20 (once per line) + SA zone 5.00, with the notice.
    $this->getJson($this->tenantUrl($shop->tenant, '/checkout/fragment'))
        ->assertOk()
        ->assertJsonPath('data.shipping.state', 'ok')
        ->assertJsonPath('data.delivery_notice', 'Prices updated for delivery to '.$shop->sa->name)
        ->assertSessionHas(StorefrontContext::DELIVERY_COUNTRY_SESSION_KEY, $shop->sa->id);

    // The cart (and the pages) now price for SA; a second look has nothing new to say.
    $this->getJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart'))
        ->assertOk()
        ->assertJsonPath('data.country_id', $shop->sa->id)
        ->assertJsonPath('data.totals.items_total.amount', 5880);
    $this->getJson($this->tenantUrl($shop->tenant, '/checkout/fragment'))->assertJsonPath('data.delivery_notice', null);
});

it('selects a saved address of the switcher country and preselects it at checkout (#198)', function (): void {
    $shop = checkoutShop();
    $aeAddress = $shop->tenant->run(fn () => CustomerAddress::factory()->create(['customer_id' => $shop->customer->id, 'country_id' => $shop->ae->id])->id);
    $this->actingAsCustomer($shop->customer, $shop->tenant);
    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])->assertCreated();

    $this->post($this->tenantUrl($shop->tenant, '/preferences'), ['country_id' => $shop->ae->id])
        ->assertSessionHas(StorefrontContext::COUNTRY_SESSION_KEY, $shop->ae->id)
        ->assertSessionHas(StorefrontContext::DELIVERY_ADDRESS_SESSION_KEY, $aeAddress);

    // The AE address is the checkout's shipping address: AE has no rule, so paying is blocked.
    $this->getJson($this->tenantUrl($shop->tenant, '/checkout/fragment'))
        ->assertOk()
        ->assertJsonPath('data.shipping.state', 'unavailable')
        ->assertJsonPath('data.delivery_notice', null);

    // Back to SA: its default address is selected again.
    $saAddress = $shop->tenant->run(fn () => CustomerAddress::query()->where('country_id', $shop->sa->id)->value('id'));
    $this->post($this->tenantUrl($shop->tenant, '/preferences'), ['country_id' => $shop->sa->id])
        ->assertSessionHas(StorefrontContext::COUNTRY_SESSION_KEY, $shop->sa->id)
        ->assertSessionHas(StorefrontContext::DELIVERY_ADDRESS_SESSION_KEY, $saAddress);
});

it('prices a guest cart for the switcher country (#198)', function (): void {
    $shop = shopSetup();
    $this->withSession([StorefrontContext::COUNTRY_SESSION_KEY => $shop->sa->id]);

    $this->postJson($this->tenantUrl($shop->tenant, '/store-api/v1/cart/items'), ['store_product_id' => $shop->catalog->id, 'quantity' => 2])
        ->assertCreated()
        ->assertJsonPath('data.country_id', $shop->sa->id)
        ->assertJsonPath('data.totals.items_total.amount', 5880)
        ->assertJsonPath('data.totals.shipping.amount', 500);
});
