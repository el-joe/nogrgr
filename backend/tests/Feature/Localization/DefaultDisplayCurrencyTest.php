<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Repositories\Contracts\CurrencyRepositoryContract;
use App\Modules\Localization\Services\StoreCurrencyService;

/*
| Default display currency (decision #182): exactly one currency carries the flag, it
| must stay active and cannot be deleted, and it is the display fallback (never USD itself).
*/

function defaultCurrencyAdmin(?string $permission = 'localization.currencies.manage'): Admin
{
    test()->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(array_values(array_filter(['dashboard.view', $permission])));

    return $admin;
}

function defaultCurrencyFixtures(): array
{
    app(CurrencyRepositoryContract::class)->forgetDefaultDisplay();

    return [
        Currency::factory()->create(['code' => 'USD', 'is_base' => true, 'is_default' => true, 'is_active' => true, 'rate' => '1.000000']),
        Currency::factory()->create(['code' => 'EUR', 'is_active' => true, 'rate' => '0.900000', 'rate_synced_at' => now()]),
    ];
}

it('moves the default flag to one currency and uses it as the display fallback', function (): void {
    [$usd, $eur] = defaultCurrencyFixtures();
    $this->actingAs(defaultCurrencyAdmin(), 'admin');

    expect(app(StoreCurrencyService::class)->fallback())->toBeNull();

    $this->patchJson($this->centralUrl("/admin/localization/currencies/{$eur->id}/default"))->assertOk();

    expect($eur->refresh()->is_default)->toBeTrue()
        ->and($usd->refresh()->is_default)->toBeFalse()
        ->and(Currency::query()->where('is_default', true)->count())->toBe(1)
        ->and(app(StoreCurrencyService::class)->fallback()?->code)->toBe('EUR');
});

it('keeps the default currency active and undeletable', function (): void {
    [, $eur] = defaultCurrencyFixtures();
    $this->actingAs(defaultCurrencyAdmin(), 'admin');
    $this->patchJson($this->centralUrl("/admin/localization/currencies/{$eur->id}/default"))->assertOk();

    $this->patchJson($this->centralUrl("/admin/localization/currencies/{$eur->id}/active"), ['is_active' => false])->assertStatus(422);
    $this->deleteJson($this->centralUrl("/admin/localization/currencies/{$eur->id}"))->assertStatus(422);

    expect($eur->refresh()->is_active)->toBeTrue();
});

it('refuses an inactive currency as default and needs the manage permission', function (): void {
    [, $eur] = defaultCurrencyFixtures();
    $eur->update(['is_active' => false]);

    $this->actingAs(defaultCurrencyAdmin('localization.currencies.view'), 'admin');
    $this->patchJson($this->centralUrl("/admin/localization/currencies/{$eur->id}/default"))->assertForbidden();

    $this->actingAs(defaultCurrencyAdmin(), 'admin');
    $this->patchJson($this->centralUrl("/admin/localization/currencies/{$eur->id}/default"))->assertStatus(422);

    expect($eur->refresh()->is_default)->toBeFalse();
});

it('sets the default from the edit form switch', function (): void {
    [$usd, $eur] = defaultCurrencyFixtures();
    $this->actingAs(defaultCurrencyAdmin(), 'admin');

    $this->putJson($this->centralUrl("/admin/localization/currencies/{$eur->id}"), [
        'name' => ['en' => 'Euro', 'ar' => 'يورو'], 'symbol' => '€', 'decimals' => 2, 'is_active' => '1', 'is_default' => '1', 'sort_order' => 1,
    ])->assertOk();

    expect($eur->refresh()->is_default)->toBeTrue()->and($usd->refresh()->is_default)->toBeFalse();
});
