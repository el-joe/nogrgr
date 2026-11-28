<?php

use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Http\Request;

/*
| The store URL (also the base of tenant upload URLs such as hero banners) keeps a
| non-standard request port, so images load on dev servers like vendor.localhost:8000.
*/

function storeUrlFor(string $requestUrl): string
{
    app()->instance('request', Request::create($requestUrl));
    $tenant = new Tenant(['slug' => 'shop']);

    return StoreSettingsService::storeUrl($tenant);
}

it('keeps a non-standard port', function (): void {
    expect(storeUrlFor('http://shop.localhost:8000/'))->toEndWith(':8000')
        ->toStartWith('http://');
});

it('omits the standard ports', function (string $url): void {
    expect(storeUrlFor($url))->not->toMatch('/:\d+$/');
})->with(['http://shop.example.test/', 'https://shop.example.test/']);
