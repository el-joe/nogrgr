<?php

use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Services\StoreThemeService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Commerce/FulfilmentHelpers.php';

/*
| Souqify offers hub (Figma 283:23155 / empty 284:23764): the bare /offers draws one rail per
| live flash sale with its countdown strip; "view all" opens the filtered Souqify listing.
*/

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('central');
    $this->seed(ThemeCatalogSeeder::class);
    $this->shop = shopSetup();
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-1'));
    tenancy()->end();
    $this->url = fn (string $path): string => $this->tenantUrl($this->shop->tenant, $path);
    $this->sa = ['storefront.country_id' => $this->shop->sa->id];
});

it('shows the empty state when the store has no offers', function (): void {
    $this->withSession($this->sa)->get(($this->url)('/offers'))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.offers')
        ->assertSee('sqo-empty', false)
        ->assertSee(__st('souqify_offers.empty_title'))
        ->assertDontSee('sqo-section', false);
});

it('draws a rail per live flash sale with a countdown strip and a view all listing', function (): void {
    $sale = FlashSale::factory()->create(['title' => ['en' => 'Mega Sale'], 'discount_percentage' => 50]);
    $sale->products()->sync([$this->shop->central->id]);

    $this->withSession($this->sa)->get(($this->url)('/offers'))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.offers')
        ->assertSee('Mega Sale')
        ->assertSee('sqo-strip-violet', false)
        ->assertSee('data-countdown', false)
        ->assertSee('flash_sale=central%3A'.$sale->id, false)
        ->assertSee('data-add-to-cart', false);

    $this->withSession($this->sa)->get(($this->url)('/offers?flash_sale=central:'.$sale->id))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.listing')
        ->assertSee('Mega Sale')
        ->assertSee('name="flash_sale"', false);

    $this->withSession($this->sa)->get(($this->url)('/offers?flash_sale=central:999999'))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.listing')
        ->assertDontSee('data-product="', false);
});
