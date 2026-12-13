<?php

use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Models\StorePage;
use App\Modules\Storefront\Services\Menus\StoreMenuService;
use App\Modules\Storefront\Services\Pages\StorePageService;
use Illuminate\Support\Str;

/*
| Vendor › Store design › Menus: the theme footer is seeded once (idempotent), footer
| columns + links (page / built-in / custom targets, drag between columns, on / off), the
| bottom bar and header links render in the storefront footer / store bar; a page's
| "Show in footer" follows its footer link; permissions and tenant isolation.
*/

beforeEach(function (): void {
    $this->tenant = $this->createTenant('menus-'.Str::lower(Str::random(6)), ['name' => 'Megz']);
    $this->owner = $this->createVendorOwner($this->tenant);
    $this->tenant->run(fn () => app(StorePageService::class)->ensureSystemPages('Megz'));
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/store/menus'.$path);
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->storefront = fn (): string => $this->get($this->tenantUrl($this->tenant, '/pages/about'))->assertOk()->getContent();
});

it('seeds the theme footer once and renders it from the menu data', function (): void {
    $seeded = $this->tenant->run(fn (): array => [app(StoreMenuService::class)->ensureDefaults('Megz'), app(StoreMenuService::class)->ensureDefaults('Megz')]);

    expect($seeded)->toBe([true, false]);
    $this->tenant->run(function (): void {
        expect(StoreMenuColumn::query()->count())->toBe(3)
            ->and(StoreMenuLink::query()->where('placement', MenuLinkPlacement::Legal->value)->count())->toBeGreaterThan(0)
            ->and(StoreMenuLink::query()->where('target_type', MenuLinkTarget::Page->value)->count())->toBeGreaterThan(0);
    });

    expect(($this->storefront)())->toContain(__st('shell.footer.columns.company'))->toContain('pages/about');
});

it('guards the menus with store.menus permissions', function (): void {
    $viewer = $this->tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', 'store.menus.view']);

        return $staff;
    });

    $this->actingAsVendor($viewer, $this->tenant);
    $this->get(($this->url)())->assertOk()->assertSee(__('content::store_menus.read_only'))->assertDontSee('data-remote-modal="menus-modal"', false);
    $this->postJson(($this->url)('/columns'), ['title' => ['en' => 'X', 'ar' => 'س']])->assertForbidden();
    $this->postJson(($this->url)('/links'), [])->assertForbidden();
    $this->postJson(($this->url)('/links/sort'), ['placement' => 'header', 'ids' => [1]])->assertForbidden();
    $this->postJson(($this->url)('/reset'))->assertForbidden();
});

it('adds columns and links, moves a link between columns, hides and deletes them', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);
    $this->get(($this->url)())->assertOk();

    $this->postJson(($this->url)('/columns'), ['title' => ['en' => '']])->assertUnprocessable()->assertJsonValidationErrors(['title.en', 'title.ar']);
    $this->postJson(($this->url)('/columns'), ['title' => ['en' => 'Shop', 'ar' => 'تسوق']])->assertCreated();
    $shop = $this->tenant->run(fn (): StoreMenuColumn => StoreMenuColumn::query()->whereNull('key')->sole());

    $this->get(($this->url)('/links/create?placement=footer&column='.$shop->id), $this->ajax)->assertOk()->assertSee('menus-form', false);
    $this->postJson(($this->url)('/links'), ['placement' => 'footer', 'column_id' => $shop->id, 'target_type' => 'custom', 'url' => 'javascript:alert(1)', 'label' => ['en' => 'X', 'ar' => 'س']])
        ->assertUnprocessable()->assertJsonValidationErrors(['url']);
    $this->postJson(($this->url)('/links'), ['placement' => 'footer', 'column_id' => $shop->id, 'target_type' => 'custom', 'url' => 'https://wholesale.example.com', 'label' => ['en' => 'Wholesale', 'ar' => 'الجملة'], 'is_active' => 1])->assertCreated();
    $this->postJson(($this->url)('/links'), ['placement' => 'footer', 'column_id' => $shop->id, 'target_type' => 'builtin', 'target_ref' => ['builtin' => 'offers'], 'is_active' => 1])->assertCreated();

    expect(($this->storefront)())->toContain('Shop')->toContain('Wholesale')->toMatch('#<a href="https://wholesale\.example\.com"[^>]*target="_blank"#');

    [$wholesale, $offers] = $this->tenant->run(fn (): array => StoreMenuLink::query()->where('column_id', $shop->id)->orderBy('sort_order')->get()->all());
    $company = $this->tenant->run(fn (): StoreMenuColumn => StoreMenuColumn::query()->where('key', 'company')->sole());

    // Drag "Offers" onto the Company column, then hide "Wholesale".
    $this->postJson(($this->url)('/links/sort'), ['placement' => 'footer', 'column_id' => $company->id, 'ids' => [$offers->id]])->assertOk();
    $this->patchJson(($this->url)("/links/{$wholesale->id}/active"), ['is_active' => 0])->assertOk();
    $this->tenant->run(fn () => expect($offers->fresh()->column_id)->toBe($company->id));
    expect(($this->storefront)())->not->toContain('wholesale.example.com');

    $this->postJson(($this->url)('/columns/sort'), ['ids' => [$shop->id, $company->id]])->assertOk();
    $this->tenant->run(fn () => expect($shop->fresh()->sort_order)->toBeLessThan($company->fresh()->sort_order));

    $this->deleteJson(($this->url)("/columns/{$shop->id}"))->assertOk();
    $this->tenant->run(fn () => expect(StoreMenuLink::query()->whereKey($wholesale->id)->exists())->toBeFalse());
});

it('keeps a page "Show in footer" in step with its footer link', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);
    $this->get(($this->url)())->assertOk();
    $about = $this->tenant->run(fn (): StorePage => StorePage::query()->where('slug', 'about')->sole());
    $link = $this->tenant->run(fn (): StoreMenuLink => StoreMenuLink::query()->where('target_type', 'page')->where('target_ref', (string) $about->id)->firstOrFail());

    $this->patchJson(($this->url)("/links/{$link->id}/active"), ['is_active' => 0])->assertOk();
    $this->tenant->run(fn () => expect($about->fresh()->show_in_footer)->toBeFalse());

    $this->tenant->run(fn () => app(StorePageService::class)->setFlag($about->fresh(), 'show_in_footer', true));
    $this->tenant->run(fn () => expect($link->fresh()->is_active)->toBeTrue());

    $this->tenant->run(fn () => app(StorePageService::class)->setFlag($about->fresh(), 'show_in_footer', false));
    $this->tenant->run(fn () => expect(StoreMenuLink::query()->where('target_ref', (string) $about->id)->where('target_type', 'page')->exists())->toBeFalse());
});

it('manages header links in the store bar and restores the theme footer', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->postJson(($this->url)('/links'), ['placement' => 'header', 'target_type' => 'custom', 'url' => '/track', 'label' => ['en' => 'Track order', 'ar' => 'تتبع الطلب'], 'is_active' => 1])->assertCreated();
    expect(($this->storefront)())->toContain('data-store-bar')->toContain('Track order');

    $this->tenant->run(fn () => StoreMenuColumn::query()->each(fn (StoreMenuColumn $column) => app(StoreMenuService::class)->deleteColumn($column)));
    $this->postJson(($this->url)('/reset'))->assertOk();
    $this->tenant->run(fn () => expect(StoreMenuColumn::query()->count())->toBe(3)->and(StoreMenuLink::query()->where('placement', 'header')->count())->toBe(1));
});

it('keeps each store to its own menus', function (): void {
    $other = $this->createTenant('menus-o-'.Str::lower(Str::random(6)));
    $foreign = $other->run(fn (): StoreMenuLink => StoreMenuLink::query()->forceCreate(['id' => 700, 'placement' => 'header', 'target_type' => 'custom', 'label' => json_encode(['en' => 'Foreign']), 'url' => '/x']));
    $this->actingAsVendor($this->owner, $this->tenant);

    $this->getJson(($this->url)("/links/{$foreign->id}/edit"))->assertNotFound();
    $this->deleteJson(($this->url)("/links/{$foreign->id}"))->assertNotFound();
    $this->get(($this->url)('?tab=header'))->assertOk()->assertDontSee('Foreign');
    $other->run(fn () => expect(StoreMenuLink::query()->count())->toBe(1));
});
