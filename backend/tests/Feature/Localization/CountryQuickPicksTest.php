<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Localization\Models\Country;

/*
| Decision #203: the admin picks the store setup quick-pick countries (Admin › Localization ›
| Countries); only enabled countries; list column + filter. Amendment: positions stay unique and
| contiguous (1..N): insert shifts down, move shifts the ones in between, remove closes the gap.
*/

/**
 * Starts from no quick picks, then makes the given countries quick picks at 1..N in that order.
 *
 * @return list<Country>
 */
function quickPickLineup(int $count): array
{
    Country::query()->update(['is_quick_pick' => false, 'quick_pick_order' => null]);

    return collect(range(1, $count))->map(fn (int $position): Country => Country::factory()->quickPick($position)->create())->all();
}

/**
 * @return list<int> country ids by quick-pick position
 */
function quickPickIds(): array
{
    return Country::query()->where('is_quick_pick', true)->orderBy('quick_pick_order')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
}

/**
 * @return list<int>
 */
function quickPickPositions(): array
{
    return Country::query()->where('is_quick_pick', true)->orderBy('quick_pick_order')->pluck('quick_pick_order')->map(fn (mixed $order): int => (int) $order)->all();
}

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
    quickPickLineup(3);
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
    quickPickLineup(4);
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

it('turns a quick pick on from the list at the last position', function (): void {
    $lineup = quickPickLineup(3);
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertOk();

    expect($country->refresh())
        ->is_quick_pick->toBeTrue()
        ->quick_pick_order->toBe(4)
        ->and(quickPickIds())->toBe([$lineup[0]->id, $lineup[1]->id, $lineup[2]->id, $country->id]);
});

it('puts a country back last from the list even when it had a stale position', function (): void {
    quickPickLineup(3);
    $country = Country::factory()->create(['quick_pick_order' => 2]);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$country->id}/quick-pick"), ['is_quick_pick' => 1])
        ->assertOk();

    expect($country->refresh()->quick_pick_order)->toBe(4)
        ->and(quickPickPositions())->toBe([1, 2, 3, 4]);
});

it('inserts at a taken position and shifts that country and the ones after down', function (): void {
    $lineup = quickPickLineup(4);
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 2]))
        ->assertOk();

    expect(quickPickIds())->toBe([$lineup[0]->id, $country->id, $lineup[1]->id, $lineup[2]->id, $lineup[3]->id])
        ->and(quickPickPositions())->toBe([1, 2, 3, 4, 5]);
});

it('clamps a position past the end to the last place', function (): void {
    $lineup = quickPickLineup(2);
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$country->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 50]))
        ->assertOk();

    expect($country->refresh()->quick_pick_order)->toBe(3)
        ->and(quickPickIds())->toBe([$lineup[0]->id, $lineup[1]->id, $country->id]);
});

it('moves a quick pick up and shifts the ones in between down', function (): void {
    [$a, $b, $c, $d] = quickPickLineup(4);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$d->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 1]))
        ->assertOk();

    expect(quickPickIds())->toBe([$d->id, $a->id, $b->id, $c->id])
        ->and(quickPickPositions())->toBe([1, 2, 3, 4]);
});

it('moves a quick pick down and shifts the ones in between up', function (): void {
    [$a, $b, $c, $d] = quickPickLineup(4);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$a->id}"), quickPickPayload(['is_quick_pick' => 1, 'quick_pick_order' => 3]))
        ->assertOk();

    expect(quickPickIds())->toBe([$b->id, $c->id, $a->id, $d->id])
        ->and(quickPickPositions())->toBe([1, 2, 3, 4]);
});

it('closes the gap when a quick pick is turned off in the form', function (): void {
    [$a, $b, $c] = quickPickLineup(3);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->putJson($this->centralUrl("/admin/localization/countries/{$a->id}"), quickPickPayload(['is_quick_pick' => 0]))
        ->assertOk();

    expect(quickPickIds())->toBe([$b->id, $c->id])
        ->and(quickPickPositions())->toBe([1, 2]);
});

it('closes the gap when a quick pick is turned off from the list', function (): void {
    [$a, $b, $c] = quickPickLineup(3);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$b->id}/quick-pick"), ['is_quick_pick' => 0])
        ->assertOk();

    expect(quickPickIds())->toBe([$a->id, $c->id])
        ->and(quickPickPositions())->toBe([1, 2]);
});

it('closes the gap when a quick-pick country is disabled', function (): void {
    [$a, $b, $c] = quickPickLineup(3);

    $this->actingAs(quickPickAdmin(), 'admin')
        ->patchJson($this->centralUrl("/admin/localization/countries/{$a->id}/active"), ['is_active' => 0])
        ->assertOk();

    expect(quickPickIds())->toBe([$b->id, $c->id])
        ->and(quickPickPositions())->toBe([1, 2]);
});

it('offers positions up to N + 1 on the edit form of a new quick pick', function (): void {
    quickPickLineup(3);
    $country = Country::factory()->create();

    $this->actingAs(quickPickAdmin(), 'admin')
        ->get($this->centralUrl("/admin/localization/countries/{$country->id}/edit"))
        ->assertOk()
        ->assertSee('max="4"', false);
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
