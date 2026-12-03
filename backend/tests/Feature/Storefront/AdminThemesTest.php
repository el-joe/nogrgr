<?php

use App\Modules\Localization\Models\Country;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Models\Theme;
use App\Modules\Storefront\Support\ThemeSectionLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once dirname(__DIR__).'/Commerce/CommerceHelpers.php';

/*
| Admin theme catalogue (decisions #119 / #120): ADM-086 / 086a themes (13 seeded, activate /
| deactivate, platform default must be active, edit + preview image, allowed countries),
| ADM-087 home sections (order + on / off, reset) with their permissions. ADM-088 template
| parts were removed by the client: their old URL is gone.
*/

beforeEach(function (): void {
    $this->seed(ThemeCatalogSeeder::class);
    $this->theme = fn (string $slug): Theme => Theme::query()->where('slug', $slug)->firstOrFail();
    $this->url = fn (string $path = ''): string => $this->centralUrl('/admin/storefront/'.$path);
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
});

it('seeds the 13 themes with Ecommet as the platform default, idempotently', function (): void {
    $this->seed(ThemeCatalogSeeder::class);

    expect(Theme::query()->count())->toBe(13)
        ->and(Theme::query()->where('is_default', true)->pluck('slug')->all())->toBe(['ecommet'])
        ->and(Theme::query()->where('family', 'elora')->count())->toBe(6)
        ->and(Theme::query()->where('family', 'souqify')->count())->toBe(6);
});

it('guards the theme pages and actions with the storefront theme permissions', function (): void {
    $theme = ($this->theme)('elora-2');

    $this->get(($this->url)('themes'))->assertRedirect($this->centralUrl('/admin/login'));

    $this->actingAs(commerceAdmin([]), 'admin');
    $this->getJson(($this->url)('themes'))->assertForbidden();
    $this->getJson(($this->url)('home-sections'))->assertForbidden();

    $this->actingAs(commerceAdmin(['storefront.themes.view']), 'admin');
    $this->get(($this->url)('themes'))->assertOk()->assertSee('Elora Bloom')->assertDontSee(route('admin.storefront.themes.edit', $theme), false);
    $this->get(($this->url)('template-parts'))->assertNotFound();
    $this->postJson(($this->url)("themes/{$theme->id}/deactivate"))->assertForbidden();
    $this->postJson(($this->url)("themes/{$theme->id}/default"))->assertForbidden();
    $this->putJson(($this->url)("home-sections/{$theme->id}"), ['order' => ['hero']])->assertForbidden();
});

it('lists every theme with status, default badge and the confirm actions', function (): void {
    $this->actingAs(commerceAdmin(), 'admin');
    ($this->theme)('souqify-4')->update(['is_active' => false]);

    $response = $this->get(($this->url)('themes'))->assertOk();
    $body = $response->getContent();

    expect(substr_count((string) $body, 'data-theme-card='))->toBe(13);
    $response->assertSee(__('content::admin_themes.default'))
        ->assertSee(route('admin.storefront.themes.activate', ($this->theme)('souqify-4')), false)
        ->assertSee(route('admin.storefront.themes.default', ($this->theme)('elora-1')), false)
        ->assertDontSee(route('admin.storefront.themes.deactivate', ($this->theme)('ecommet')), false)
        ->assertSee(__('content::admin_themes.confirm.deactivate'))
        ->assertSee(__('content::admin_themes.custom.empty'));
});

it('activates and deactivates themes but never the platform default', function (): void {
    $this->actingAs(commerceAdmin(), 'admin');
    $elora = ($this->theme)('elora-3');

    $this->postJson(($this->url)("themes/{$elora->id}/deactivate"))->assertOk()->assertJsonPath('redirect', route('admin.storefront.themes.index'));
    expect($elora->fresh()->is_active)->toBeFalse();

    $this->postJson(($this->url)("themes/{$elora->id}/activate"))->assertOk();
    expect($elora->fresh()->is_active)->toBeTrue();

    $this->postJson(($this->url)('themes/'.($this->theme)('ecommet')->id.'/deactivate'))->assertUnprocessable()->assertJsonValidationErrors('is_active');
    expect(($this->theme)('ecommet')->is_active)->toBeTrue();
});

it('sets one platform default, which must be active', function (): void {
    $this->actingAs(commerceAdmin(), 'admin');
    $souqify = ($this->theme)('souqify-1');
    $off = ($this->theme)('elora-6');
    $off->update(['is_active' => false]);

    $this->postJson(($this->url)("themes/{$off->id}/default"))->assertUnprocessable()->assertJsonValidationErrors('is_default');

    $this->postJson(($this->url)("themes/{$souqify->id}/default"))->assertOk();
    expect(Theme::query()->where('is_default', true)->pluck('slug')->all())->toBe(['souqify-1']);
});

it('edits the name, description and preview image of a theme', function (): void {
    Storage::fake('public');
    $this->actingAs(commerceAdmin(), 'admin');
    $theme = ($this->theme)('elora-1');

    $this->get(($this->url)("themes/{$theme->id}/edit"), $this->ajax)->assertOk()->assertSee('theme-form', false);

    $this->post(($this->url)("themes/{$theme->id}"), [
        '_method' => 'PUT',
        'name' => ['en' => 'Elora Classic', 'ar' => 'إيلورا كلاسيك'],
        'description' => ['en' => 'Editorial fashion layout.', 'ar' => ''],
        'preview' => [UploadedFile::fake()->image('preview.png', 800, 600)],
    ], ['Accept' => 'application/json'])->assertOk();

    $theme->refresh();
    expect($theme->getTranslation('name', 'en'))->toBe('Elora Classic')
        ->and($theme->getTranslation('description', 'ar', false))->toBe('')
        ->and($theme->preview_path)->not->toBeNull();
    Storage::disk('public')->assertExists($theme->preview_path);
    $old = $theme->preview_path;

    // No new upload and no kept tile = remove the uploaded preview.
    $this->putJson(($this->url)("themes/{$theme->id}"), ['name' => ['en' => 'Elora Classic', 'ar' => 'إيلورا كلاسيك']])->assertOk();
    expect($theme->fresh()->preview_path)->toBeNull();
    Storage::disk('public')->assertMissing($old);

    $this->putJson(($this->url)("themes/{$theme->id}"), ['name' => ['en' => '']])->assertUnprocessable()->assertJsonValidationErrors('name.en');
});

it('saves the allowed countries of a theme (none = all countries)', function (): void {
    $this->actingAs(commerceAdmin(), 'admin');
    $sa = Country::factory()->iso('SA')->create();
    $ae = Country::factory()->iso('AE')->create();
    $theme = ($this->theme)('souqify-2');

    $this->get(($this->url)("themes/{$theme->id}/countries"), $this->ajax)->assertOk()->assertSee('data-country-all', false);

    $this->putJson(($this->url)("themes/{$theme->id}/countries"), ['country_ids' => [$sa->id, $ae->id]])->assertOk();
    expect($theme->countries()->pluck('countries.id')->sort()->values()->all())->toBe(collect([$sa->id, $ae->id])->sort()->values()->all())
        ->and($theme->fresh()->allowsCountry($sa->id))->toBeTrue();

    $this->putJson(($this->url)("themes/{$theme->id}/countries"), [])->assertOk();
    expect($theme->countries()->count())->toBe(0)
        ->and($theme->fresh()->allowsCountry($ae->id))->toBeTrue();

    $this->putJson(($this->url)("themes/{$theme->id}/countries"), ['country_ids' => [999999]])->assertUnprocessable();
});

it('orders and switches the home sections of a theme and resets them', function (): void {
    $this->actingAs(commerceAdmin(), 'admin');
    $theme = ($this->theme)('elora-2');
    $keys = ThemeSectionLibrary::keys(ThemeFamily::Elora, 2);

    $this->get(($this->url)('home-sections?theme='.$theme->id))->assertOk()
        ->assertSee(__('content::admin_themes.sections.types.hero'))
        ->assertSee('data-section-item', false);

    $order = array_reverse($keys);
    $enabled = array_values(array_diff($keys, ['badges']));
    $this->putJson(($this->url)("home-sections/{$theme->id}"), ['order' => $order, 'enabled' => $enabled])->assertOk();

    $saved = $theme->fresh()->home_sections;
    expect(array_column($saved, 'key'))->toBe($order)
        ->and(collect($saved)->firstWhere('key', 'badges')['enabled'])->toBeFalse();

    $this->putJson(($this->url)("home-sections/{$theme->id}"), ['order' => $keys, 'enabled' => []])->assertUnprocessable()->assertJsonValidationErrors('enabled');

    $this->deleteJson(($this->url)("home-sections/{$theme->id}"))->assertOk();
    expect($theme->fresh()->home_sections)->toBeNull();
});
