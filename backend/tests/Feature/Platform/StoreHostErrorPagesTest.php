<?php

use App\Modules\Platform\Enums\DomainRequestStatus;
use App\Modules\Platform\Models\DomainRequest;
use App\Shared\Tenancy\CentralDomains;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Store host problems (decision #201): unknown / reserved sub-domains, www, unconnected
| custom domains get an explained page in the central design (never a bare framework page),
| JSON keeps JSON, every error response is noindex.
*/

it('explains an unknown store sub-domain with a 404 in the central design', function (): void {
    $host = 'no-store-'.uniqid().'.'.CentralDomains::primary();

    $this->get('http://'.$host.'/')
        ->assertNotFound()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('Store not found')
        ->assertSee('There is no store at '.$host, false)
        ->assertSee('data-page="site-error"', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('normalize.css', false);
});

it('explains an unknown store sub-domain in arabic from the browser language', function (): void {
    $this->get('http://no-store-'.uniqid().'.'.CentralDomains::primary().'/some/page', ['Accept-Language' => 'ar-EG,ar;q=0.9'])
        ->assertNotFound()
        ->assertSee('dir="rtl"', false)
        ->assertSee('المتجر غير موجود');
});

it('answers json for an unknown store sub-domain when json is asked for', function (): void {
    $this->getJson('http://no-store-'.uniqid().'.'.CentralDomains::primary().'/cart')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Store not found');
});

it('says a reserved platform sub-domain is not a store address', function (): void {
    $this->get('http://mail.'.CentralDomains::primary().'/')
        ->assertNotFound()
        ->assertSee('This is not a store address');
});

it('sends www. to the central website with the same path', function (): void {
    $this->get('http://www.'.CentralDomains::primary().'/pricing?x=1')
        ->assertRedirect('http://'.CentralDomains::primary().'/pricing?x=1')
        ->assertStatus(301);
});

it('explains a custom domain that no store connected', function (): void {
    $this->get('http://shop-'.uniqid().'.example.org/')
        ->assertNotFound()
        ->assertSee('Domain not connected');
});

it('explains a custom domain that waits for dns verification', function (): void {
    $shop = shopSetup();
    $host = 'pending-'.uniqid().'.example.org';
    DomainRequest::factory()->create(['tenant_id' => $shop->tenant->id, 'host' => $host, 'status' => DomainRequestStatus::Pending]);

    $this->get('http://'.$host.'/')
        ->assertNotFound()
        ->assertSee('Domain not verified yet')
        ->assertDontSee($shop->tenant->name);
});

it('renders the central page for statuses without a figma frame', function (string $method, int $status, string $text): void {
    $this->call($method, $this->centralUrl('/'))
        ->assertStatus($status)
        ->assertSee($text);
})->with([
    'method not allowed' => ['DELETE', 405, 'That action is not allowed here'],
]);

it('renders the themed store page with the store shell for a wrong method', function (): void {
    $shop = shopSetup();

    $this->call('DELETE', $this->tenantUrl($shop->tenant, '/cart'))
        ->assertStatus(405)
        ->assertSee('That action is not allowed here')
        ->assertSee('data-theme-family="ecommet"', false);
});

it('keeps json errors on the store api', function (): void {
    $shop = shopSetup();

    $this->getJson($this->tenantUrl($shop->tenant, '/store-api/v1/no-such-endpoint'))
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});
