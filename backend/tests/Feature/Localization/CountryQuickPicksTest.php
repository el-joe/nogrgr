<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Localization\Models\Country;

/*
| Decision #203: the admin picks the store setup quick-pick countries (Admin › Localization ›
| Countries); only enabled countries; list column + filter.
*/

function quickPickAdmin(): Admin
{
    test()->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view', 'localization.countries.view', 'localization.countries.manage']);

    return $admin;
}

/**
 * @return array<string, mixed>
 */
function quickPickPayload(array $overrides = []): array
{
    return [
        'name' => ['en' => 'Morocco', 'ar' => 'المغرب'],
        'is_active' => 1,
        ...$overrides,
    ];
}

it('turns a country into a quick pick with its order', function (): void {
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 3]))
        ->assertOk();

    expect($country->refresh())
        ->is_quick_pick->toBeTrue()
        ->quick_pick_order->toBe(3);
});

it('clears the order when the quick pick is turned off', function (): void {
    $country = Country::factory()->quickPick(2)->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_quick_pick' => 0, 'quick_pick_order' => 2]))
        ->assertOk();

    expect($country->refresh())
        ->is_quick_pick->toBeFalse()
        ->quick_pick_order->toBeNull();
});

it('requires an order for a quick pick', function (): void {
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quick_pick_order']);
});

it('refuses a quick pick on a disabled country', function (): void {
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_active' => 0, 'is_quick_pick' => 1, 'quick_pick_order' => 1]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_quick_pick' => __('localization::admin.countries.quick_pick_inactive')]);

    expect($country->refresh()->is_quick_pick)->toBeFalse();
});

it('drops a country from the quick picks when it is disabled from the list', function (): void {
    $country = Country::factory()->quickPick(4)->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/active"), ['is_active' => 0])
        ->assertOk();

    expect($country->refresh())
        ->is_active->toBeFalse()
        ->is_quick_pick->toBeFalse()
        ->quick_pick_order->toBeNull();
});

it('filters the countries table by quick pick and shows the badge', function (): void {
    $pick = Country::factory()->quickPick(5)->create();
    $other = Country::factory()->create();

    $response = $this->actingAs(quickPickAdmin(), 'admin')
        ->getJson($this->centralUrl('/admin/localization/countries/data?quick_pick=quick_pick&length=500'))
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($pick->id)->not->toContain($other->id)
        ->and(collect($response->json('data'))->firstWhere('id', $pick->id)['is_quick_pick'])->toContain('#5');
});

it('shows the quick pick switch and order on the edit form', function (): void {
    $country = Country::factory()->quickPick(7)->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->get($this->centralUrl("/admin/localization/countries/{$country->id}/edit"))
        ->assertOk()
        ->assertSee('name="is_quick_pick"', false)
        ->assertSee('name="quick_pick_order"', false)
        ->assertSee(__('localization::admin.countries.fields.quick_pick'));
});

it('turns a quick pick on from the list with the next position', function (): void {
    Country::factory()->quickPick(900)->create();
    $country = Country::factory()->create();
    $expected = (int) Country::query()->where('is_quick_pick', true)->max('quick_pick_order') + 1;

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertOk();

    expect($country->refresh())
        ->is_quick_pick->toBeTrue()
        ->quick_pick_order->toBe($expected);
});

it('keeps an existing position when the list switch turns a quick pick on', function (): void {
    $country = Country::factory()->create(['quick_pick_order' => 2]);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertOk();

    expect($country->refresh()->quick_pick_order)->toBe(2);
});

it('turns a quick pick off from the list and clears its position', function (): void {
    $country = Country::factory()->quickPick(3)->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 0])
        ->assertOk();

    expect($country->refresh())
        ->is_quick_pick->toBeFalse()
        ->quick_pick_order->toBeNull();
});

it('refuses the list quick pick switch on a disabled country', function (): void {
    $country = Country::factory()->inactive()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('message', __('localization::admin.countries.quick_pick_inactive'));

    expect($country->refresh()->is_quick_pick)->toBeFalse();
});

it('guards the list quick pick switch with the manage permission', function (): void {
    test()->seed(CentralPermissionSeeder::class);
    $viewer = Admin::factory()->create();
    $viewer->givePermissionTo(['dashboard.view', 'localization.countries.view']);
    $country = Country::factory()->create();

    $this->actingAs($viewer, 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertForbidden();
});
