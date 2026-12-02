<?php

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Modules\Catalog\Services\BadgeService;
use App\Modules\Localization\Models\Country;

require_once __DIR__.'/CatalogHelpers.php';

/*
| Badges hub per country (decision #182): `?country=<id>` edits that country's own list
| and never the "All countries" list (country_id 0).
*/

function badgeCountryIds(BadgeType $type, int $countryId): array
{
    $badge = ProductBadge::query()->where('type', $type->value)->sole();

    return ProductBadgeAssignment::query()->where('product_badge_id', $badge->id)->where('country_id', $countryId)->orderBy('sort_order')->pluck('product_id')->all();
}

it('assigns, sorts and removes products on one country list only', function (): void {
    $country = Country::factory()->create(['is_active' => true]);
    [$a, $b, $c] = Product::factory()->count(3)->create()->all();
    app(BadgeService::class)->ensureBadges();
    $this->actingAs(catalogAdmin(['catalog.badges.view', 'catalog.badges.manage']), 'admin');
    $base = '/admin/catalog/badges/featured';

    $this->postJson($this->centralUrl($base.'/products'), ['product_ids' => [$a->id]])->assertOk();
    $this->postJson($this->centralUrl($base.'/products?country='.$country->id), ['product_ids' => [$b->id, $c->id]])->assertOk();

    expect(badgeCountryIds(BadgeType::Featured, 0))->toBe([$a->id])
        ->and(badgeCountryIds(BadgeType::Featured, $country->id))->toBe([$b->id, $c->id]);

    $this->putJson($this->centralUrl($base.'/order?country='.$country->id), ['ids' => [$c->id, $b->id]])->assertOk();
    $this->deleteJson($this->centralUrl($base.'/products/'.$b->id.'?country='.$country->id))->assertOk();

    expect(badgeCountryIds(BadgeType::Featured, $country->id))->toBe([$c->id])
        ->and(badgeCountryIds(BadgeType::Featured, 0))->toBe([$a->id]);

    $this->get($this->centralUrl($base.'?country='.$country->id))->assertOk()->assertSee($c->name)->assertDontSee($a->name);
});

it('starts a country list as a copy of the all-countries list', function (): void {
    $country = Country::factory()->create(['is_active' => true]);
    [$a, $b] = Product::factory()->count(2)->create()->all();
    app(BadgeService::class)->ensureBadges();
    $this->actingAs(catalogAdmin(['catalog.badges.view', 'catalog.badges.manage']), 'admin');

    $this->postJson($this->centralUrl('/admin/catalog/badges/new_in/products'), ['product_ids' => [$b->id, $a->id]])->assertOk();
    $this->postJson($this->centralUrl('/admin/catalog/badges/new_in/copy?country='.$country->id))->assertOk();
    $this->postJson($this->centralUrl('/admin/catalog/badges/new_in/copy'))->assertStatus(422);

    expect(badgeCountryIds(BadgeType::NewIn, $country->id))->toBe(badgeCountryIds(BadgeType::NewIn, 0));
});

it('rejects an unknown or inactive country and needs the manage permission', function (): void {
    $inactive = Country::factory()->create(['is_active' => false]);
    $active = Country::factory()->create(['is_active' => true]);
    $product = Product::factory()->create();
    app(BadgeService::class)->ensureBadges();

    $this->actingAs(catalogAdmin(['catalog.badges.view']), 'admin');
    $this->postJson($this->centralUrl('/admin/catalog/badges/new_in/copy?country='.$active->id))->assertForbidden();

    $this->actingAs(catalogAdmin(['catalog.badges.view', 'catalog.badges.manage']), 'admin');
    $this->postJson($this->centralUrl('/admin/catalog/badges/new_in/products?country='.$inactive->id), ['product_ids' => [$product->id]])->assertStatus(422);
    $this->getJson($this->centralUrl('/admin/catalog/badges/new_in?country=999999'))->assertStatus(422);
});
