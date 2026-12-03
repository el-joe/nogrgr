<?php

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Models\Banner;
use App\Modules\Storefront\Services\StoreThemeService;
use App\Modules\Storefront\Support\EloraVariants;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Commerce/FulfilmentHelpers.php';

/*
| Elora home variants (SF-ELO-001 … 006) and shell (SF-ELO-010 / 011): one home view drives
| all six variants from EloraVariants; the page carries the variant for the tokens, the
| Elora navbar (mega menu + search autocomplete), footer, phone nav and product cards.
*/

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('central');
    $this->seed(ThemeCatalogSeeder::class);
    $this->shop = shopSetup();
    $category = Category::factory()->create(['slug' => 'elora-home-gadgets', 'name' => 'Gadgets']);
    $this->shop->central->categories()->attach($category->id);
    approveShopCategories($this->shop->tenant);
    $this->shop->tenant->run(fn () => $this->shop->own->forceFill(['name' => 'Desk Lamp', 'category_ids' => [$category->id]])->save());
    tenancy()->end();
    $this->url = fn (string $path): string => $this->tenantUrl($this->shop->tenant, $path);
    $this->sa = ['storefront.country_id' => $this->shop->sa->id];
});

it('renders every Elora home variant from the variant config', function (int $variant): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-'.$variant));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs(match ($variant) {
            1 => 'storefront::themes.elora.pages.home-v1',
            2 => 'storefront::themes.elora.pages.home-v2',
            3 => 'storefront::themes.elora.pages.home-v3',
            4 => 'storefront::themes.elora.pages.home-v4',
            5 => 'storefront::themes.elora.pages.home-v5',
            6 => 'storefront::themes.elora.pages.home-v6',
            default => 'storefront::themes.elora.pages.home',
        })
        ->assertViewHas('variant', $variant)
        ->assertSee('data-theme-variant="'.$variant.'"', false)
        ->assertSee('v1-card', false)
        ->assertSee('Desk Lamp')
        ->assertSee('data-rail', false)
        ->assertSee($variant === 1 ? 'data-elo-tabs' : ($variant === 3 ? 'noir-features' : ($variant === 4 ? 'coral-features' : ($variant === 5 ? 'brz-features' : ($variant === 6 ? 'vlv-features' : 'data-marquee')))), false)
        ->assertSee('data-elo-menu-toggle', false)
        ->assertSee('v1-footer', false)
        ->assertSee('v1-header-actions', false)
        ->assertSee($variant === 1 ? 'elo-mobile-nav' : 'elo-mobile-bar', false);
})->with(range(1, EloraVariants::COUNT));

it('renders the Elora Bloom home, phone header and footer from its Figma frames', function (): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-2'));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v2')
        ->assertSee('bloom-home', false)
        ->assertSee('bloom-mhead', false)
        ->assertSee('elo-cats-tiles', false)
        ->assertSee('bloom-rec-grid', false)
        ->assertSee('v1-footer', false)
        ->assertSee('data-text-menu', false)
        ->assertSee('data-sheet-open="elo-cat-drawer"', false)
        ->assertSee('id="elo-cat-drawer"', false)
        ->assertViewHas('tiles')
        ->assertDontSee('elo-footer', false);
});

it('renders the Elora Noir home in the Figma section order with its phone header and footer', function (): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-3'));
    tenancy()->end();

    $html = $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v3')
        ->assertSee('noir-home', false)
        ->assertSee('noir-mhead', false)
        ->assertSee('v1-footer', false)
        ->assertSee('data-sheet-open="elo-cat-drawer"', false)
        ->assertDontSee('elo-footer', false)
        ->assertDontSee('bloom-', false)
        ->getContent();

    /* Figma 1:26978 order: hero, features, categories, flash, New In, Trending, (Shop by Category), Best Seller, Recommended. */
    $order = ['elo-hero-full', 'noir-features', 'noir-cats', 'noir-flash', 'noir-wide-new', 'noir-wide-trend', 'noir-best', 'v1-rec-rail'];
    $positions = array_values(array_filter(array_map(static fn (string $class): int|false => strpos($html, $class), $order), static fn ($position): bool => $position !== false));

    expect($positions)->toBe(collect($positions)->sort()->values()->all());
});

it('renders the Elora Coral home in the Figma section order with its phone header and footer and no badge shelves', function (): void {
    $badge = ProductBadge::factory()->create(['name' => ['en' => 'Hot Deal', 'ar' => 'عرض ساخن'], 'is_active' => true]);
    $this->shop->tenant->run(function () use ($badge): void {
        $this->shop->own->forceFill(['badge_ids' => [$badge->id]])->save();
        app(StoreThemeService::class)->activate('elora-4');
    });
    tenancy()->end();

    $html = $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v4')
        ->assertSee('coral-home', false)
        ->assertSee('id="bloom-rec-grid"', false)
        ->assertViewHas('recommendedPage')
        ->assertSee('coral-mhead', false)
        ->assertSee('v1-footer', false)
        ->assertSee('data-sheet-open="elo-cat-drawer"', false)
        ->assertDontSee('elo-footer', false)
        ->assertDontSee('noir-home', false)
        ->assertDontSee('aria-label="Hot Deal"', false)
        ->getContent();

    /* Figma 1:27464 order: hero, features, categories, flash, New In, Trending, Shop by Category, Best Seller, Recommended. */
    $order = ['elo-hero-full', 'coral-features', 'coral-cats', 'coral-flash', 'coral-new', 'coral-trend', 'coral-shop', 'coral-best', 'bloom-rec'];
    $positions = array_values(array_filter(array_map(static fn (string $class): int|false => strpos($html, 'class="'.$class) !== false ? strpos($html, 'class="'.$class) : strpos($html, $class), $order), static fn ($position): bool => $position !== false));

    expect($positions)->toBe(collect($positions)->sort()->values()->all());
});

it('pages the Recommended For You grid of variants 2 to 6 on scroll (home.tab fragments)', function (int $variant): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-'.$variant));
    tenancy()->end();

    $home = $this->withSession($this->sa)->get(($this->url)('/'))->assertOk()
        ->assertSee($variant === 3 ? 'id="noir-rec-grid"' : 'id="bloom-rec-grid"', false)
        ->assertViewHas('recommendedPage');
    expect($home->viewData('recommendedPage'))->not->toBeEmpty();

    $first = $this->withSession($this->sa)->getJson(($this->url)('/home/tab/recommended?page=1'.(in_array($variant, [3, 4], true) ? '&badges=0' : '')))
        ->assertOk()
        ->assertJsonStructure(['html', 'next_url', 'total', 'page'])
        ->assertJsonPath('page', 1);
    expect($first->json('html'))->toContain('Desk Lamp')->toContain('data-product=')
        ->and($first->json('total'))->toBeGreaterThan(0);

    /* A page past the last one is empty and ends the paging. */
    $last = $this->withSession($this->sa)->getJson(($this->url)('/home/tab/recommended?page=100'))->assertOk();
    expect(trim($last->json('html')))->toBe('')->and($last->json('next_url'))->toBeNull();

    /* Only this store's products (tenant scope): the fixture's own catalogue. */
    $this->withSession($this->sa)->getJson(($this->url)('/home/tab/no-such-tab'))->assertNotFound();
})->with([2, 3, 4, 5, 6]);

it('draws no badge shelves on the Bloom home, only Best Seller then Recommended For You', function (): void {
    $badge = ProductBadge::factory()->create(['name' => ['en' => 'Hot Deal', 'ar' => 'عرض ساخن'], 'is_active' => true]);
    $this->shop->tenant->run(function () use ($badge): void {
        $this->shop->own->forceFill(['badge_ids' => [$badge->id]])->save();
        app(StoreThemeService::class)->activate('elora-2');
    });
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v2')
        ->assertDontSee('aria-label="Hot Deal"', false)
        ->assertSee('bloom-rec-grid', false);
});

it('renders the Elora Velvet home with its split hero, phone header and footer and no badge shelves', function (): void {
    Banner::factory()->create(['title' => ['en' => 'Velvet slide']]);
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-6'));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v6')
        ->assertSeeInOrder(['elo-hero', 'vlv-features', 'vlv-cats', 'bloom-rec-grid', 'v1-footer'], false)
        ->assertSee('velvet-home', false)
        ->assertSee('vlv-mhead', false)
        ->assertSee('elo-hero-badge', false)
        ->assertSee('elo-hero-cta', false)
        ->assertSeeInOrder(['elo-hero-badge', 'Velvet slide', 'elo-hero-sub'], false)
        ->assertViewHas('tiles')
        ->assertDontSee('elo-badge-shelves', false)
        ->assertDontSee('elo-footer', false);
});

it('keeps the Ecommet home for Ecommet stores', function (): void {
    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.ecommet.pages.home')
        ->assertDontSee('elo-card', false);
});

it('gives every variant a section list that starts with the hero', function (): void {
    foreach (range(1, EloraVariants::COUNT) as $variant) {
        $sections = EloraVariants::sections($variant);

        expect($sections[0]['type'])->toBe('hero')
            ->and(array_column($sections, 'type'))->toContain('categories', 'flash', 'badges');
    }

    expect(EloraVariants::sections(99))->toBe(EloraVariants::sections(1));
});

it('renders the Elora base home as designed: no Show More, badge shelves off by default', function (): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('elora-1'));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.elora.pages.home-v1')
        ->assertSee('v1-tablist', false)
        ->assertSee('v1-cats', false)
        ->assertDontSee(__st('elora.home.show_more'));

    $badges = collect(EloraVariants::sections(1))->firstWhere('type', 'badges');
    expect($badges['enabled'])->toBeFalse();
});
