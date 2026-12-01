<?php

use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
| VEN-006 shell (decision #101) with the grouped side nav of decision #158 (Figma 292:53124):
| nine collapsible groups in the SPEC order, each child keeping its own permission; the
| group of the current page is open; fluid content without the old 1156 cap; the top bar
| of 12:15522 with the store menu that carries Support / Help center / Notifications.
*/

it('ships the nine side-nav groups in the Figma order, each child with a route and permission', function (): void {
    $items = collect(config('navigation.vendor'))->flatMap(fn (array $section): array => $section['items']);

    expect($items->pluck('key')->all())->toBe([
        'home', 'analytics', 'catalog', 'sales', 'requests', 'store', 'marketing', 'finance', 'settings',
    ])
        ->and($items->every(fn (array $item): bool => ($item['type'] ?? null) === 'group' && str_starts_with((string) $item['icon'], 'tp-')))->toBeTrue()
        ->and($items->flatMap(fn (array $item): array => $item['children'])->every(fn (array $child): bool => isset($child['route'], $child['permission'])))->toBeTrue()
        ->and(collect($items->firstWhere('key', 'catalog')['children'])->pluck('key')->first())->toBe('catalog.opportunities');
});

it('renders groups as buttons with aria-expanded and opens the group of the current page', function (): void {
    $tenant = $this->createTenant('acme', ['name' => 'Acme Store']);
    $owner = $this->createVendorOwner($tenant);

    $html = $this->actingAsVendor($owner, $tenant)
        ->get($this->tenantUrl($tenant, 'admin/sales/orders'))
        ->assertOk()
        ->assertSee('data-nav-multi', false)
        ->assertDontSee('data-sidebar-pinned', false)
        ->assertDontSee('max-w-[1156px]', false)
        ->assertSee('vnd-content', false)
        ->assertSee('vnd-bnav', false)
        ->getContent();

    expect($html)
        ->toMatch('#<li class="vnd-nav-group" data-nav-group="sales" data-nav-item="sales"\s+data-open data-active-group\s*>\s*<button type="button" data-nav-group-toggle class="[^"]*is-group-active[^"]*" aria-expanded="true" aria-controls="nav-sub-sales"#')
        ->toMatch('#data-nav-group="catalog" data-nav-item="catalog"\s*>\s*<button type="button" data-nav-group-toggle class="[^"]*" aria-expanded="false" aria-controls="nav-sub-catalog"#')
        ->toContain('id="nav-sub-catalog"')
        // Decision #165: only the active group is rendered open, nothing remembered client side.
        ->and(preg_match_all('#data-nav-group="[^"]+" data-nav-item="[^"]+"\s+data-open#', $html))->toBe(1)
        ->and(preg_match_all('#data-nav-group-toggle class="[^"]*" aria-expanded="true"#', $html))->toBe(1)
        ->and($html)
        ->toMatch('#<a href="'.preg_quote($this->tenantUrl($tenant, 'admin/sales/orders'), '#').'" class="ui-nav-link vnd-nav-child is-active"\s*aria-current="page"\s*>#');
});

it('hides children without permission, drops empty groups and renders a one-child group as a leaf', function (): void {
    $tenant = $this->createTenant('acme');
    $staff = $tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', 'orders.view']);

        return $staff;
    });

    $this->actingAsVendor($staff, $tenant)
        ->get($this->tenantUrl($tenant, 'admin/dashboard'))
        ->assertOk()
        ->assertSee('data-nav-group="home"', false)
        ->assertDontSee('data-nav-group="finance"', false)
        ->assertDontSee('data-nav-item="finance"', false)
        ->assertDontSee('data-nav-group="catalog"', false)
        ->assertDontSee($this->tenantUrl($tenant, 'admin/sales/returns'), false)
        // Sales and Settings each keep one visible child (Orders / Account): plain links.
        ->assertDontSee('data-nav-group="sales"', false)
        ->assertSee('<li data-nav-item="sales">', false)
        ->assertSee('<li data-nav-item="settings">', false);
});

it('matches query children: an analytics tab is active only on its own tab', function (): void {
    $tenant = $this->createTenant('acme');
    $owner = $this->createVendorOwner($tenant);

    $html = $this->actingAsVendor($owner, $tenant)
        ->get($this->tenantUrl($tenant, 'admin/analytics?tab=clv'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toMatch('#<a href="[^"]*admin/analytics\?tab=clv" class="ui-nav-link vnd-nav-child is-active"\s*aria-current="page"\s*>#')
        ->toMatch('#<a href="[^"]*admin/analytics\?tab=orders" class="ui-nav-link vnd-nav-child"\s*>#')
        ->toMatch('#data-nav-group="analytics" data-nav-item="analytics"\s+data-open#');
});

it('keeps vendor views free of the old 1156 content cap', function (): void {
    $offenders = collect(File::allFiles(base_path('app/Modules')))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.blade.php') && str_contains($file->getPathname(), 'vendor'))
        ->filter(fn (SplFileInfo $file): bool => str_contains((string) file_get_contents($file->getPathname()), 'max-w-[1156px]'))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('puts support, help center and notifications in the store menu by permission', function (): void {
    $tenant = $this->createTenant('acme');
    $owner = $this->createVendorOwner($tenant);

    $this->actingAsVendor($owner, $tenant)
        ->get($this->tenantUrl($tenant, 'admin/dashboard'))
        ->assertOk()
        ->assertSee(__('platform::vendor.topbar.store_menu'))
        ->assertSee($this->tenantUrl($tenant, 'admin/support'), false)
        ->assertSee(__('navigation.vendor.help_center'));

    $staff = $tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo('dashboard.view');

        return $staff;
    });

    $this->actingAsVendor($staff, $tenant)
        ->get($this->tenantUrl($tenant, 'admin/dashboard'))
        ->assertOk()
        ->assertDontSee($this->tenantUrl($tenant, 'admin/support'), false)
        ->assertDontSee(__('platform::vendor.topbar.country'));
});

it('exposes the size, status and pill hooks the vendor kit styles', function (): void {
    expect(Blade::render('<x-ui::button size="xl">Go</x-ui::button>'))->toContain('ui-btn-xl', 'h-14')
        ->and(Blade::render('<x-ui::button>Go</x-ui::button>'))->toContain('ui-btn-md')
        ->and(Blade::render('<x-ui::status status="processing" />'))->toContain('data-status="processing"', 'ui-badge')
        ->and(Blade::render('<x-ui::page-header title="T" :breadcrumbs="[\'A\' => null]" />'))->toContain('data-crumbs="1"', 'ui-page-title')
        ->and(Blade::render('<x-ui::tabs id="t" variant="pill" :items="[\'a\' => \'A\', \'b\' => \'B\']" />'))->toContain('ui-tabs-pill', 'ui-tab-pill');
});
