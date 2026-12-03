<?php

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Storefront\Database\Seeders\SouqifyHomeDemoSeeder;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Models\StoreBanner;
use App\Modules\Storefront\Models\Theme;
use App\Modules\Storefront\Services\Banners\BannerCatalog;
use App\Modules\Storefront\Services\Catalog\HomeService;
use App\Modules\Storefront\Services\Layouts\HomeSectionHydrator;
use App\Modules\Storefront\Services\StoreThemeService;
use App\Modules\Storefront\Support\SouqifyVariants;
use App\Modules\Storefront\Support\ThemeSectionLibrary;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Commerce/FulfilmentHelpers.php';

/*
| Souqify home variants (SF-SQF-001 … 006) and shell (SF-SQF-010 / 011): one home view drives
| all six variants from SouqifyVariants; the page carries the variant for the tokens, the
| Souqify navbar (category mega menu + scoped search with autocomplete), footer, phone tab
| bar and product cards; the hero side / promo banners and the scroll-paged recommended grid.
*/

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('central');
    $this->seed(ThemeCatalogSeeder::class);
    $this->shop = shopSetup();
    $category = Category::factory()->create(['slug' => 'souqify-home-gadgets', 'name' => 'Gadgets']);
    $this->shop->central->categories()->attach($category->id);
    approveShopCategories($this->shop->tenant);
    $this->category = $category;
    $this->shop->tenant->run(fn () => $this->shop->own->forceFill(['name' => 'Desk Lamp', 'category_ids' => [$category->id]])->save());
    tenancy()->end();
    $this->url = fn (string $path): string => $this->tenantUrl($this->shop->tenant, $path);
    $this->sa = ['storefront.country_id' => $this->shop->sa->id];
});

function souqifyStoreBanner(BannerPlacement $placement, int $sort = 1): StoreBanner
{
    return StoreBanner::query()->create(['placement' => $placement, 'title' => ['en' => 'Banner '.$sort], 'image_path' => 'storefront/banners/test-'.$sort.'.webp', 'sort_order' => $sort, 'is_active' => true]);
}

it('renders every Souqify home variant from the variant config', function (int $variant): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-'.$variant));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.home')
        ->assertViewHas('variant', $variant)
        ->assertSee('data-theme-variant="'.$variant.'"', false)
        ->assertSee('sq-pc', false)
        ->assertSee('Desk Lamp')
        ->assertSee('data-rail', false)
        ->assertSee('data-marquee', false)
        ->assertSee($variant === 1 ? 'sq-cats-squares' : 'sq-shop-', false)
        ->assertSee('data-sq-menu-toggle', false)
        ->assertSee('name="cat[]"', false)
        ->assertSee('sq-footer', false)
        ->assertSee('sq-tabbar', false)
        ->assertSee('sq-mobile-head', false)
        ->assertDontSee('elo-card', false)
        ->assertDontSee('eco-card', false);
})->with(range(1, SouqifyVariants::COUNT));

it('renders the Souqify home in Arabic', function (): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-3'));
    tenancy()->end();

    $this->withSession($this->sa + ['locale' => 'ar'])->get(($this->url)('/?lang=ar'))
        ->assertOk()
        ->assertViewIs('storefront::themes.souqify.pages.home')
        ->assertSee('dir="rtl"', false)
        ->assertSee('sq-pc', false)
        ->assertSee('تسوق حسب القسم');
});

it('draws no badge shelves on any Souqify home, even from a saved layout', function (): void {
    $badge = ProductBadge::factory()->create(['name' => ['en' => 'Hot Deal', 'ar' => 'عرض ساخن'], 'is_active' => true]);
    $this->shop->tenant->run(function () use ($badge): void {
        $this->shop->own->forceFill(['badge_ids' => [$badge->id]])->save();
        app(StoreThemeService::class)->activate('souqify-2');
    });
    tenancy()->end();
    Theme::query()->where('slug', 'souqify-2')->sole()->update(['home_sections' => [['key' => 'hero', 'enabled' => true], ['key' => 'badges', 'enabled' => true]]]);

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewHas('homeSections', fn (array $sections): bool => ! in_array('badges', array_column($sections, 'type'), true))
        ->assertDontSee('aria-label="Hot Deal"', false);
});

it('passes the hero side banners (at most two) and the promo banners to the view', function (int $count): void {
    $this->shop->tenant->run(function () use ($count): void {
        app(StoreThemeService::class)->activate('souqify-1');

        foreach (range(1, 3) as $index) {
            if ($index <= $count) {
                souqifyStoreBanner(BannerPlacement::HomeSide, $index);
            }
        }

        souqifyStoreBanner(BannerPlacement::HomePromo);
    });
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewHas('sideBanners', fn (array $banners): bool => count($banners) === min($count, 2))
        ->assertViewHas('promoBanners', fn (array $banners): bool => count($banners) === 1);
})->with([0, 1, 2, 3]);

it('fills the free Market hero side slots with further hero banners', function (int $sides, int $heroes, int $tiles, int $fillers): void {
    $this->shop->tenant->run(function () use ($sides, $heroes): void {
        app(StoreThemeService::class)->activate('souqify-1');

        for ($index = 1; $index <= $heroes; $index++) {
            souqifyStoreBanner(BannerPlacement::HomeHero, $index);
        }

        for ($index = 1; $index <= $sides; $index++) {
            souqifyStoreBanner(BannerPlacement::HomeSide, 10 + $index);
        }
    });
    tenancy()->end();

    $html = $this->withSession($this->sa)->get(($this->url)('/'))->assertOk()->getContent();

    expect(substr_count($html, 'sq-banner-side'))->toBe($tiles)
        ->and(preg_match_all('/class="sq-banner sq-banner-side max-lg:hidden"/', $html))->toBe($fillers)
        ->and(str_contains($html, 'data-sq-hero='))->toBe($heroes > 1)
        ->and(str_contains($html, 'sq-hgrid-side'))->toBe($tiles > 0);
})->with([
    'single' => [0, 1, 0, 0],
    'two heroes' => [0, 2, 1, 1],
    'three heroes' => [0, 4, 2, 2],
    'one side banner' => [1, 1, 1, 0],
    'one side and a filler' => [1, 3, 2, 1],
    'two side banners' => [2, 3, 2, 0],
]);

it('lets the page builder pick the hero side banners', function (): void {
    $picked = $this->shop->tenant->run(function (): int {
        app(StoreThemeService::class)->activate('souqify-1');
        souqifyStoreBanner(BannerPlacement::HomeSide, 1);

        return souqifyStoreBanner(BannerPlacement::HomeSide, 2)->id;
    });
    tenancy()->end();

    $hero = collect(SouqifyVariants::sections(1))->firstWhere('type', 'hero');
    $field = collect(ThemeSectionLibrary::schema(ThemeFamily::Souqify, $hero))->firstWhere('name', 'side_banners');
    expect($field['placement'])->toBe('home.side');

    $this->shop->tenant->run(function () use ($picked): void {
        $section = app(HomeSectionHydrator::class)->section(ThemeFamily::Souqify, ['type' => 'hero', 'style' => 'deck', 'settings' => ['side_banners' => ['vendor:'.$picked]]]);
        $banners = app(HomeService::class)->souqifyBanners([$section], [])['sideBanners'];

        expect($banners)->toHaveCount(1)->and($banners[0]->id)->toBe($picked);
    });
});

it('pages the Souqify Recommended Products grid on scroll (home.tab cards)', function (int $variant): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-'.$variant));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertViewHas('recommendedPage', fn (array $cards): bool => $cards !== [] && count($cards) <= HomeService::SOUQIFY_RECOMMENDED_PAGE)
        ->assertViewHas('recommendedNext', null);

    $response = $this->withSession($this->sa)->getJson(($this->url)('/home/tab/recommended?page=1'))
        ->assertOk()
        ->assertJsonStructure(['html', 'next_url']);

    expect($response->json('html'))->toContain('<li class="min-w-0" data-reveal="fade-up">', 'sq-pc', 'Desk Lamp')
        ->not->toContain('elo-card', 'eco-card');
})->with([1, 4]);

it('uses the Souqify card on the shared inner listings', function (): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-5'));
    tenancy()->end();

    $this->withSession($this->sa)->get(($this->url)('/new-in'))
        ->assertOk()
        // The listing pages use the Souqify listing "Deal Card" (Figma 1:75691 / m 1:76327, decision #148), not the home rail card.
        ->assertSee('sqp-card', false)
        ->assertSee('data-add-to-cart', false)
        ->assertSee('Desk Lamp');
});

it('gives every variant a section list from the hero to the recommended grid, without badge shelves', function (): void {
    foreach (range(1, SouqifyVariants::COUNT) as $variant) {
        $sections = SouqifyVariants::sections($variant);

        expect($sections[0]['type'])->toBe('hero')
            ->and(array_column($sections, 'type'))->toContain('features', 'categories', 'flash', 'recommended')
            ->not->toContain('badges')
            ->and(collect($sections)->firstWhere('type', 'recommended')['style'])->toBe('grid');
    }

    expect(ThemeSectionLibrary::keys(ThemeFamily::Souqify, 1))->toBe([
        'hero', 'features', 'rail.trending', 'categories', 'flash', 'rail.best', 'promos', 'rail.newRail',
        'side.offers', 'featured.topRated', 'rail.deals', 'rail.offers', 'rail.topRated', 'recommended',
    ]);

    expect(SouqifyVariants::sections(99))->toBe(SouqifyVariants::sections(1));
});

it('lists exactly the Figma sections of Souqify Fresh in the Figma order (desktop 1:81585, phone 1:78202)', function (): void {
    expect(ThemeSectionLibrary::keys(ThemeFamily::Souqify, 2))->toBe([
        'hero', 'features', 'categories', 'flash', 'wide.newRail', 'rail.trending', 'shop-categories', 'best.best', 'recommended',
    ]);

    $sections = collect(SouqifyVariants::sections(2))->keyBy('type');

    expect($sections['hero']['style'])->toBe('fresh')
        ->and($sections['features']['style'])->toBe('fresh')
        ->and($sections['best']['style'])->toBe('groups')
        ->and(collect(SouqifyVariants::sections(3))->firstWhere('type', 'hero')['style'])->toBe('tech')
        ->and(collect(SouqifyVariants::sections(4))->firstWhere('type', 'hero')['style'])->toBe('home')
        ->and(collect(SouqifyVariants::sections(5))->firstWhere('type', 'hero')['style'])->toBe('kids')
        ->and(collect(SouqifyVariants::sections(6))->firstWhere('type', 'hero')['style'])->toBe('style')
        ->and(collect(SouqifyVariants::sections(6))->firstWhere('type', 'features')['style'])->toBe('style');
});

it('draws the Souqify Fresh home: full-width hero swiper, Figma feature icons, Recommended For You', function (int $sides): void {
    $this->shop->tenant->run(function () use ($sides): void {
        app(StoreThemeService::class)->activate('souqify-2');
        souqifyStoreBanner(BannerPlacement::HomeHero, 1);
        souqifyStoreBanner(BannerPlacement::HomeHero, 2);

        for ($index = 1; $index <= $sides; $index++) {
            souqifyStoreBanner(BannerPlacement::HomeSide, 10 + $index);
        }
    });
    tenancy()->end();

    $html = $this->withSession($this->sa)->get(($this->url)('/'))
        ->assertOk()
        ->assertSee('sq-hero sq-hero-fresh', false)
        ->assertSee('data-hero=', false)
        ->assertSee('sq-features-fresh', false)
        ->assertSee('sq-ico-fresh-headphones', false)
        ->assertSee('Recommended For You')
        ->assertSee('data-sq-rec', false)
        ->assertSee('sq-mobile-head-fresh', false)
        ->getContent();

    /* One banner per slide (client): no split, the side banners are further slides. */
    expect(str_contains($html, 'sq-hgrid-side'))->toBeFalse()
        ->and(substr_count($html, 'sq-banner-side'))->toBe(0)
        ->and(substr_count($html, 'aria-roledescription="slide"'))->toBeGreaterThanOrEqual(2 + $sides);
})->with([
    'two hero banners' => [0],
    'two hero + two side banners' => [2],
]);

it('seeds the Figma Fresh hero first for a store on Souqify Fresh', function (): void {
    Storage::fake('public');
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-2'));
    tenancy()->end();

    foreach (range(1, 2) as $run) {
        (new SouqifyHomeDemoSeeder)->setContainer(app())->forTenant($this->shop->tenant)->run();
    }

    $this->shop->tenant->run(function (): void {
        $heroes = app(BannerCatalog::class)->forPlacement('home.hero', $this->shop->sa->id, 'en');

        expect(collect($heroes)->where('title', 'Explore New Products'))->toHaveCount(1)
            ->and($heroes[0]->title)->toBe('Explore New Products')
            ->and($heroes[0]->width)->toBe(2880)
            ->and($heroes[0]->mobileImageUrl)->not->toBeNull();
    });
});

it('seeds one Souqify-shaped demo hero shown first, once', function (): void {
    Storage::fake('public');
    $this->shop->tenant->run(function (): void {
        app(StoreThemeService::class)->activate('souqify-1');
        souqifyStoreBanner(BannerPlacement::HomeHero, 1);
    });
    tenancy()->end();

    foreach (range(1, 2) as $run) {
        (new SouqifyHomeDemoSeeder)->setContainer(app())->forTenant($this->shop->tenant)->run();
    }

    $this->shop->tenant->run(function (): void {
        $heroes = app(BannerCatalog::class)->forPlacement('home.hero', $this->shop->sa->id, 'en');

        expect($heroes)->toHaveCount(2)
            ->and($heroes[0]->title)->toBe('Unleash the Next Gen.')
            ->and($heroes[0]->width)->toBe(1626)
            ->and($heroes[0]->mobileImageUrl)->not->toBeNull();
    });
});

it('opens the variant picker for products with options and adds simple ones directly on every page', function (string $path): void {
    $this->shop->tenant->run(fn () => app(StoreThemeService::class)->activate('souqify-1'));
    ProductVariant::factory()->create(['product_id' => $this->shop->central->id, 'title' => ['en' => 'Large'], 'stock' => 4]);
    tenancy()->end();

    $html = $this->withSession($this->sa)->get(($this->url)($path))->assertOk()->getContent();

    expect(substr_count($html, 'id="sf-variant-modal"'))->toBe(1)
        ->and($html)->toMatch('/data-variant-picker data-product-id="'.$this->shop->catalog->id.'"/')
        ->and($html)->toMatch('/data-add-to-cart data-product-id="'.$this->shop->own->id.'"/')
        ->and($html)->not->toMatch('/data-add-to-cart data-product-id="'.$this->shop->catalog->id.'"/');
})->with(['/', '/new-in', '/category/souqify-home-gadgets']);
