<?php

use App\Modules\Commerce\Notifications\OrderCustomerNotification;
use App\Modules\Inventory\Notifications\BackInStockNotification;
use App\Modules\Notifications\Support\CustomerUnreadCounter;
use App\Modules\Storefront\Support\StorefrontTheme;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
| Storefront notification centre ({store}/account/inbox, storefront shell spec section 5,
| client item 13): the customer's own database notifications grouped by day, open one
| (marks it read, goes to its target), mark all read, the bell's cached unread count.
*/

dataset('families', StorefrontTheme::FAMILIES);

beforeEach(function (): void {
    Mail::fake();
    $this->tenant = $this->createTenant('acme');
    $this->customer = $this->createCustomer($this->tenant, ['name' => 'Sara Ali', 'email' => 'sara@example.test']);
    $this->other = $this->createCustomer($this->tenant, ['email' => 'omar@example.test']);
});

it('sends guests to the account login', function (): void {
    $this->get($this->tenantUrl($this->tenant, '/account/inbox'))->assertRedirect();
});

it('renders the empty state in every family', function (string $family): void {
    $tenant = $this->createTenant('shop-'.$family, ['theme_family' => $family]);
    $customer = $this->createCustomer($tenant);

    $this->actingAsCustomer($customer, $tenant)
        ->get($this->tenantUrl($tenant, '/account/inbox'))
        ->assertOk()
        ->assertSee('data-sf-inbox', false)
        ->assertSee('No notifications yet')
        ->assertSee('All caught up');
})->with('families');

it('lists only the customer own rows with unread state and the bell count', function (): void {
    $this->tenant->run(function (): void {
        $this->customer->notify(new OrderCustomerNotification(null, 'confirmation', ['order_number' => '1001'], Str::uuid()->toString()));
        $this->customer->notify(new BackInStockNotification(7, ['product.name' => 'Mini Speaker', 'store.name' => 'Acme', 'product.url' => 'https://elsewhere.test/products/7/mini-speaker']));
        $this->other->notify(new OrderCustomerNotification(null, 'confirmation', ['order_number' => '2002'], Str::uuid()->toString()));
    });

    $this->actingAsCustomer($this->customer, $this->tenant)
        ->get($this->tenantUrl($this->tenant, '/account/inbox'))
        ->assertOk()
        ->assertSee('Order 1001 confirmed')
        ->assertDontSee('Order 2002 confirmed')
        ->assertSee('2 unread')
        ->assertSee('data-inbox-group="today"', false)
        ->assertSee('data-inbox-count', false);
});

it('opens a row: marks it read and redirects on this store only', function (): void {
    $row = $this->tenant->run(function () {
        $this->customer->notify(new BackInStockNotification(7, ['product.name' => 'Mini Speaker', 'store.name' => 'Acme', 'product.url' => 'https://elsewhere.test/products/7/mini-speaker?ref=mail']));

        return $this->customer->notifications()->sole();
    });

    $response = $this->actingAsCustomer($this->customer, $this->tenant)
        ->get($this->tenantUrl($this->tenant, '/account/inbox/'.$row->id));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toEndWith('/products/7/mini-speaker?ref=mail')
        ->not->toContain('elsewhere.test');

    $this->tenant->run(fn () => expect($row->fresh()->read_at)->not->toBeNull());
});

it('answers 404 for another customer row', function (): void {
    $foreign = $this->tenant->run(function () {
        $this->other->notify(new OrderCustomerNotification(null, 'confirmation', ['order_number' => '2002'], Str::uuid()->toString()));

        return $this->other->notifications()->sole();
    });

    $this->actingAsCustomer($this->customer, $this->tenant)
        ->get($this->tenantUrl($this->tenant, '/account/inbox/'.$foreign->id))
        ->assertNotFound();

    $this->tenant->run(fn () => expect($foreign->fresh()->read_at)->toBeNull());
});

it('marks all read as JSON and drops the cached unread count', function (): void {
    $this->tenant->run(function (): void {
        $this->customer->notify(new OrderCustomerNotification(null, 'confirmation', ['order_number' => '1001'], Str::uuid()->toString()));
        expect(app(CustomerUnreadCounter::class)->count($this->customer))->toBe(1);
    });

    $this->actingAsCustomer($this->customer, $this->tenant)
        ->postJson($this->tenantUrl($this->tenant, '/account/inbox/read-all'))
        ->assertOk()
        ->assertJsonPath('data.unread_count', 0);

    $this->tenant->run(function (): void {
        expect($this->customer->unreadNotifications()->count())->toBe(0);
        app()->forgetScopedInstances();
        expect(app(CustomerUnreadCounter::class)->count($this->customer))->toBe(0);
    });
});

it('returns the next page as HTML rows for the infinite list', function (): void {
    $this->tenant->run(function (): void {
        foreach (range(1, 17) as $number) {
            $this->customer->notify(new OrderCustomerNotification(null, 'confirmation', ['order_number' => (string) (1000 + $number)], Str::uuid()->toString()));
        }
    });

    $this->actingAsCustomer($this->customer, $this->tenant)
        ->getJson($this->tenantUrl($this->tenant, '/account/inbox?page=2'))
        ->assertOk()
        ->assertJsonPath('data.next', null)
        ->assertJsonPath('data.unread_count', 17)
        ->assertSee('data-inbox-row', false);
});
