<?php

use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Catalog\Services\LabelRenderer;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Services\StoreThemeService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Commerce/FulfilmentHelpers.php';

/*
| Decision #175: platform labels render on cards and the product page, with placeholders,
| country targeting and the store's per-product hide override.
*/

it('resolves placeholders and leaves out a label whose value is unknown', function (): void {
    $renderer = new LabelRenderer;
    $stock = ProductLabel::factory()->make(['id' => 1, 'text' => ['en' => 'Only {stock} left'], 'icon' => 'flame', 'is_active' => true]);
    $plain = ProductLabel::factory()->make(['id' => 2, 'text' => ['en' => 'Gift ready'], 'icon' => null, 'is_active' => true]);

    expect($renderer->render([$stock, $plain], 5, ['{stock}' => '3'], 'en'))->toBe([
        ['id' => 1, 'icon' => 'flame', 'text' => 'Only 3 left'],
        ['id' => 2, 'icon' => null, 'text' => 'Gift ready'],
    ])->and($renderer->render([$stock, $plain], 5, ['{stock}' => null], 'en'))->toBe([['id' => 2, 'icon' => null, 'text' => 'Gift ready']]);
});

it('filters labels by country and active state', function (): void {
    $renderer = new LabelRenderer;
    $targeted = ProductLabel::factory()->make(['id' => 1, 'text' => ['en' => 'KSA only'], 'country_ids' => [7], 'is_active' => true]);
    $off = ProductLabel::factory()->make(['id' => 2, 'text' => ['en' => 'Off'], 'is_active' => false]);

    expect($renderer->render([$targeted, $off], 7, [], 'en'))->toHaveCount(1)
        ->and($renderer->render([$targeted, $off], 8, [], 'en'))->toBe([]);
});

it('shows a label on the card and the product page until the store hides it', function (): void {
    Notification::fake();
    Storage::fake('central');
    $this->seed(ThemeCatalogSeeder::class);
    $shop = shopSetup();
    $shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-1'));
    tenancy()->end();
    $label = ProductLabel::factory()->create(['text' => ['en' => 'Gift ready', 'ar' => 'جاهز للإهداء'], 'is_active' => true]);
    $shop->central->labels()->attach($label->id);
    // Attached without a catalog event: reindex the store product as a product save would.
    $shop->tenant->run(fn () => app(ProductIndexer::class)->reindex([$shop->catalog->id]));
    tenancy()->end();
    $get = function (string $path) use ($shop) {
        app()->forgetScopedInstances();

        return $this->withSession(['storefront.country_id' => $shop->sa->id])->get($this->tenantUrl($shop->tenant, $path))->assertOk();
    };

    $get('/')->assertSee('data-product-label="'.$label->id.'"', false)->assertSee('Gift ready');
    $get('/products/'.$shop->catalog->id)->assertSee('sf-plabel-gallery', false);

    $shop->tenant->run(fn () => $shop->catalog->fresh()->forceFill(['hidden_label_ids' => [$label->id]])->save());
    tenancy()->end();

    $get('/')->assertDontSee('data-product-label', false);
    $get('/products/'.$shop->catalog->id)->assertDontSee('sf-plabel-gallery', false);
});
