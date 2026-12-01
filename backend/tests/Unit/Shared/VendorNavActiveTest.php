<?php

use App\Shared\Navigation\NavigationBuilder;
use App\Shared\Routing\VendorPanel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/*
| QA-VND-004: the vendor panel nav (side nav + phone bottom nav) marks the current page
| on the store host (vendor.*) AND on the central host (/tenant/{store}/…, vendor-central.*).
*/

function vendorNavRequest(string $routeName, array $query = []): Request
{
    $request = Request::create('http://localhost/nav-active-test', 'GET', $query);
    $route = (new RoutingRoute(['GET'], 'nav-active-test', fn () => null))->name($routeName);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);

    return $request;
}

it('matches vendor.* patterns in both host modes', function (string $current, array $patterns, bool $expected): void {
    expect(VendorPanel::routeIs(vendorNavRequest($current), ...$patterns))->toBe($expected);
})->with([
    'tenant host exact' => ['vendor.dashboard', ['vendor.dashboard'], true],
    'central host exact' => ['vendor-central.dashboard', ['vendor.dashboard'], true],
    'central host wildcard' => ['vendor-central.finance.invoices.index', ['vendor.finance.*'], true],
    'central host second pattern' => ['vendor-central.onboarding.show', ['vendor.dashboard', 'vendor.onboarding*'], true],
    'central host other page' => ['vendor-central.analytics', ['vendor.dashboard'], false],
    'admin route untouched' => ['admin.dashboard', ['vendor.dashboard'], false],
    'admin pattern still works' => ['admin.orders.index', ['admin.orders.*'], true],
    'no patterns' => ['vendor.dashboard', [], false],
]);

it('marks the active item and opens its group on both hosts, keeping the query rule', function (string $prefix): void {
    Route::get('/nav-active-test/setup', fn () => 'ok')->name('vendor.navtest.setup.index');
    Route::get('/nav-active-test/orders', fn () => 'ok')->name('vendor.navtest.orders.index');
    Route::getRoutes()->refreshNameLookups();

    $config = [['key' => 's', 'label' => null, 'items' => [
        ['key' => 'group', 'label' => 'navigation.vendor.dashboard', 'children' => [
            ['key' => 'setup', 'label' => 'navigation.vendor.dashboard', 'route' => 'vendor.navtest.setup.index'],
            ['key' => 'orders', 'label' => 'navigation.vendor.dashboard', 'route' => 'vendor.navtest.orders.index'],
        ]],
        ['key' => 'returns', 'label' => 'navigation.vendor.dashboard', 'route' => 'vendor.navtest.orders.index', 'query' => ['tab' => 'returns']],
    ]]];

    $build = fn (Request $request): array => (new NavigationBuilder($request))
        ->resolveUrlsWith(fn (string $route): string => '/'.$route)
        ->build($config, null)[0]['items'];

    [$group, $returns] = $build(vendorNavRequest($prefix.'navtest.setup.create'));
    expect($group['active'])->toBeTrue()
        ->and($group['open'])->toBeTrue()
        ->and($group['children'][0]['active'])->toBeTrue()
        ->and($group['children'][1]['active'])->toBeFalse()
        ->and($returns['active'])->toBeFalse();

    [$group, $returns] = $build(vendorNavRequest($prefix.'navtest.orders.index', ['tab' => 'returns']));
    expect($returns['active'])->toBeTrue()
        ->and($group['children'][1]['active'])->toBeTrue();

    [, $returns] = $build(vendorNavRequest($prefix.'navtest.orders.index'));
    expect($returns['active'])->toBeFalse();
})->with(['tenant host' => 'vendor.', 'central host' => 'vendor-central.']);

it('opens only the group of the current page; a page in no group leaves every group collapsed (decision #165)', function (): void {
    Route::get('/nav-open-test/a', fn () => 'ok')->name('vendor.navopen.a.index');
    Route::get('/nav-open-test/b', fn () => 'ok')->name('vendor.navopen.b.index');
    Route::get('/nav-open-test/c', fn () => 'ok')->name('vendor.navopen.c.index');
    Route::getRoutes()->refreshNameLookups();

    $child = fn (string $key): array => ['key' => $key, 'label' => 'navigation.vendor.dashboard', 'route' => 'vendor.navopen.'.$key.'.index'];
    $config = [['key' => 's', 'label' => null, 'items' => [
        ['key' => 'one', 'label' => 'navigation.vendor.dashboard', 'children' => [$child('a'), $child('c')]],
        ['key' => 'two', 'label' => 'navigation.vendor.dashboard', 'children' => [$child('b'), $child('c')]],
    ]]];

    $open = fn (string $route): array => collect((new NavigationBuilder(vendorNavRequest($route)))
        ->resolveUrlsWith(fn (string $route): string => '/'.$route)
        ->build($config, null)[0]['items'])->filter(fn (array $item): bool => $item['open'])->pluck('key')->all();

    expect($open('vendor.navopen.b.index'))->toBe(['two'])
        ->and($open('vendor-central.navopen.a.index'))->toBe(['one'])
        ->and($open('vendor.profile.edit'))->toBe([]);
});
