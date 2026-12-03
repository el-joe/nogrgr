<?php

namespace App\Modules\Storefront\Database\Seeders;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Models\StoreBanner;
use App\Modules\Storefront\Services\Banners\BannerCatalog;
use App\Modules\Storefront\Services\Banners\BannerImageStore;
use App\Modules\Storefront\Services\StoreThemeService;
use App\Shared\Media\ImagePlacement;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo banners of the Souqify home (Figma 1:72835) for one store: two beside the hero
 * (`home.side`, 936 × 520 + 780 × 416 phone art, decision #214); no promo pair (client, decision #214: the demo `home.promo` banners were removed). Store (tenant) banners
 * only; a placement is only topped up to two (central + store banners count), so existing
 * banners are never changed or duplicated. A store on a Souqify theme also gets one hero shaped
 * in the standard hero shape (1440 × 540 + 780 × 416 phone, decision #214), sorted before the other slides; stores on
 * Souqify Fresh / Tech / Home / Kids / Style also get that variant's Figma hero art first.
 *
 *   DEMO_STORE=vendor php artisan db:seed --class="App\Modules\Storefront\Database\Seeders\SouqifyHomeDemoSeeder"
 */
class SouqifyHomeDemoSeeder extends Seeder
{
    /**
     * placement => [file => [title en, title ar, subtitle en, subtitle ar, link]]
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>>
     */
    private const BANNERS = [
        'home.side' => [
            'souqify-side-1' => ['Best 2024 LED Watch', 'أفضل ساعة LED لعام 2024', 'Starting at $199', 'تبدأ من 199 $', '/new-in'],
            'souqify-side-2' => ['Find the Best iPhone Deals', 'اكتشف أفضل عروض آيفون', 'Trade-in & Save', 'استبدل ووفّر', '/offers'],
        ],
    ];

    private const HERO = 'souqify-hero';

    /** Souqify Fresh (souqify-2) hero art, Figma 1:81587 (1440 x 623) / m 1:78203 (375 x 220), at 2x. */
    private const FRESH_HERO = 'souqify-fresh-hero';

    /** Souqify Tech (souqify-3) hero art, Figma 1:82290 (1440 x 581) / m 1:78652 (375 x 185). */
    private const TECH_HERO = 'souqify-tech-hero';

    /** Souqify Home (souqify-4) hero art, Figma 1:82798 (1440 x 629) / m 1:78997 (375 x 220). */
    private const HOME_HERO = 'souqify-home-hero';

    /** Souqify Kids (souqify-5) hero art, Figma 1:83159 (1440 x 627) / m 1:79318 (375 x 200). */
    private const KIDS_HERO = 'souqify-kids-hero';

    /** Souqify Style (souqify-6) hero art, Figma 1:83938 (1440 x 636) / m 1:79692 (375 x 220). */
    private const STYLE_HERO = 'souqify-style-hero';

    private ?Tenant $tenant = null;

    public function forTenant(Tenant $tenant): static
    {
        $this->tenant = $tenant;

        return $this;
    }

    public function run(): void
    {
        $slug = getenv('DEMO_STORE');
        $tenant = $this->tenant ?? Tenant::query()
            ->when(is_string($slug) && $slug !== '', fn ($query) => $query->where('slug', $slug))
            ->where('status', TenantStatus::Active->value)
            ->orderBy('id')
            ->first();

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException('No active store to fill with the Souqify home demo.');
        }

        $tenant->run(function (): void {
            $this->hero();
            $this->freshHero();
            $this->techHero();
            $this->homeHero();
            $this->kidsHero();
            $this->styleHero();
            $this->variantHeroOnly();
            $this->refreshSideArt();

            foreach (self::BANNERS as $placement => $banners) {
                $this->topUp(BannerPlacement::from($placement), $banners);
            }
        });
    }

    private function hero(): void
    {
        $paths = DemoStoreSeeder::demoBannerPaths(self::HERO);

        if (app(StoreThemeService::class)->resolveTheme(null)?->family !== ThemeFamily::Souqify || StoreBanner::query()->where(fn ($query) => $query->whereIn('image_path', $paths)->orWhere('title->en', 'Unleash the Next Gen.'))->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Unleash the Next Gen.', 'ar' => 'أطلق العنان للجيل القادم.'],
            'subtitle' => ['en' => 'Experience the future of performance with our exclusive high-end tech curated for digital pioneers.', 'ar' => 'اختبر مستقبل الأداء مع تقنياتنا الحصرية الراقية المختارة لرواد العالم الرقمي.'],
            'cta_label' => ['en' => 'Explore Collection', 'ar' => 'استكشف المجموعة'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            // Before every other slide: central and store demo slides start at 1.
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * A store on Souqify Fresh (souqify-2) gets the Figma Fresh hero (full width, 2880 x 1246 +
     * 750 x 440 phone crop) as its first slide; the Market demo slide moves behind it.
     */
    private function freshHero(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);
        $paths = DemoStoreSeeder::demoBannerPaths(self::FRESH_HERO);

        if ($theme?->family !== ThemeFamily::Souqify || (int) $theme->variant !== 2 || StoreBanner::query()->whereIn('image_path', $paths)->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::FRESH_HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::FRESH_HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->whereIn('image_path', DemoStoreSeeder::demoBannerPaths(self::HERO))->where('sort_order', 0)->update(['sort_order' => 1]);
        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Explore New Products', 'ar' => 'اكتشف منتجات جديدة'],
            'cta_label' => ['en' => 'Shop Now', 'ar' => 'تسوق الآن'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * A store on Souqify Tech (souqify-3) gets the Figma Tech hero (full width, 1440 x 581 + 750 x
     * 370 phone crop; the dark scrim is the theme's) as its first slide; the Market / Fresh demo
     * slides move behind it.
     */
    private function techHero(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);
        $paths = DemoStoreSeeder::demoBannerPaths(self::TECH_HERO);

        if ($theme?->family !== ThemeFamily::Souqify || (int) $theme->variant !== 3 || StoreBanner::query()->whereIn('image_path', $paths)->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::TECH_HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::TECH_HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->whereIn('image_path', [...DemoStoreSeeder::demoBannerPaths(self::HERO), ...DemoStoreSeeder::demoBannerPaths(self::FRESH_HERO)])->where('sort_order', 0)->update(['sort_order' => 1]);
        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Explore New Products', 'ar' => 'اكتشف منتجات جديدة'],
            'cta_label' => ['en' => 'Shop Now', 'ar' => 'تسوق الآن'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * A store on Souqify Home (souqify-4) gets the Figma Home hero (full width, 1536 x 671 + 750 x
     * 440 phone crop, the Figma fill on white; the copy is the theme's) as its first slide; the
     * other demo slides move behind it.
     */
    private function homeHero(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);
        $paths = DemoStoreSeeder::demoBannerPaths(self::HOME_HERO);

        if ($theme?->family !== ThemeFamily::Souqify || (int) $theme->variant !== 4 || StoreBanner::query()->whereIn('image_path', $paths)->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::HOME_HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::HOME_HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->whereIn('image_path', [...DemoStoreSeeder::demoBannerPaths(self::HERO), ...DemoStoreSeeder::demoBannerPaths(self::FRESH_HERO), ...DemoStoreSeeder::demoBannerPaths(self::TECH_HERO)])->where('sort_order', 0)->update(['sort_order' => 1]);
        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Explore New Products', 'ar' => 'اكتشف منتجات جديدة'],
            'cta_label' => ['en' => 'Shop Now', 'ar' => 'تسوق الآن'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * A store on Souqify Kids (souqify-5) gets the Figma Kids hero (full width, 1536 x 669 + 750 x
     * 400 phone crop, the Figma fill on white; the copy is the theme's) as its first slide; the
     * other demo slides move behind it.
     */
    private function kidsHero(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);
        $paths = DemoStoreSeeder::demoBannerPaths(self::KIDS_HERO);

        if ($theme?->family !== ThemeFamily::Souqify || (int) $theme->variant !== 5 || StoreBanner::query()->whereIn('image_path', $paths)->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::KIDS_HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::KIDS_HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Explore New Products', 'ar' => 'اكتشف منتجات جديدة'],
            'cta_label' => ['en' => 'Shop Now', 'ar' => 'تسوق الآن'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * A store on Souqify Style (souqify-6) gets the Figma Style hero (full width, 1536 x 678 + 750 x
     * 440 phone crop, the Figma fill on white; the copy is the theme's) as its first slide; the
     * other demo slides move behind it.
     */
    private function styleHero(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);
        $paths = DemoStoreSeeder::demoBannerPaths(self::STYLE_HERO);

        if ($theme?->family !== ThemeFamily::Souqify || (int) $theme->variant !== 6 || StoreBanner::query()->whereIn('image_path', $paths)->exists()) {
            return;
        }

        $images = app(BannerImageStore::class);
        $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::STYLE_HERO.'.avif'));
        $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.self::STYLE_HERO.'-mobile.avif'), ImagePlacement::BannerMobile);

        StoreBanner::query()->create([
            'placement' => BannerPlacement::HomeHero,
            'title' => ['en' => 'Explore New Products', 'ar' => 'اكتشف منتجات جديدة'],
            'cta_label' => ['en' => 'Shop Now', 'ar' => 'تسوق الآن'],
            'image_path' => $image['path'],
            'image_width' => $image['width'],
            'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'],
            'mobile_image_width' => $mobile['width'],
            'mobile_image_height' => $mobile['height'],
            'link_url' => '/new-in',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    /**
     * The Fresh / Tech / Home / Kids / Style demo heroes are variant art: only the store's own variant shows its
     * one (a Tech store never shows the purple Fresh slide and the other way round); switching
     * back re-activates it and makes it the first slide again (QA-SQH-001: a re-activated hero kept
     * sort 1 and sat behind the Market / Elora demo slides).
     */
    private function variantHeroOnly(): void
    {
        $theme = app(StoreThemeService::class)->resolveTheme(null);

        if ($theme?->family !== ThemeFamily::Souqify) {
            return;
        }

        foreach ([2 => self::FRESH_HERO, 3 => self::TECH_HERO, 4 => self::HOME_HERO, 5 => self::KIDS_HERO, 6 => self::STYLE_HERO] as $variant => $file) {
            StoreBanner::query()
                ->whereIn('image_path', DemoStoreSeeder::demoBannerPaths($file))
                ->update([
                    'is_active' => (int) $theme->variant === $variant,
                    'sort_order' => (int) $theme->variant === $variant ? 0 : 1,
                ]);
        }

        // The Market demo slide leads again on the variants without their own hero art.
        StoreBanner::query()
            ->whereIn('image_path', DemoStoreSeeder::demoBannerPaths(self::HERO))
            ->update(['sort_order' => in_array((int) $theme->variant, [2, 3, 4, 5, 6], true) ? 1 : 0]);
    }

    /**
     * Stores seeded before the Figma art (1:72836) get the new image and copy on their untouched
     * demo side rows (demo file path and old demo title); edited rows are left alone.
     */
    private function refreshSideArt(): void
    {
        $images = app(BannerImageStore::class);
        $old = ['souqify-side-1' => 'Gift ideas', 'souqify-side-2' => 'Style picks'];

        foreach (self::BANNERS[BannerPlacement::HomeSide->value] as $file => [$titleEn, $titleAr, $subtitleEn, $subtitleAr]) {
            $banner = StoreBanner::query()->whereIn('image_path', DemoStoreSeeder::demoBannerPaths($file))->first();

            if (! $banner instanceof StoreBanner || ($banner->getTranslations('title')['en'] ?? null) !== $old[$file]) {
                continue;
            }

            $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.$file.'.avif'));
            $banner->update(['title' => ['en' => $titleEn, 'ar' => $titleAr], 'subtitle' => ['en' => $subtitleEn, 'ar' => $subtitleAr]]);
        }
    }

    /**
     * @param  array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>  $banners
     */
    private function topUp(BannerPlacement $placement, array $banners): void
    {
        $images = app(BannerImageStore::class);
        $missing = count($banners) - count(app(BannerCatalog::class)->all($placement));
        $sort = 0;

        foreach ($banners as $file => [$titleEn, $titleAr, $subtitleEn, $subtitleAr, $link]) {
            $sort++;

            if ($missing <= 0 || StoreBanner::query()->whereIn('image_path', DemoStoreSeeder::demoBannerPaths($file))->exists()) {
                continue;
            }

            $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.$file.'.avif'));
            $mobile = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.$file.'-mobile.avif'), ImagePlacement::BannerMobile);

            StoreBanner::query()->create([
                'placement' => $placement,
                'title' => ['en' => $titleEn, 'ar' => $titleAr],
                'subtitle' => ['en' => $subtitleEn, 'ar' => $subtitleAr],
                'cta_label' => ['en' => 'Shop now', 'ar' => 'تسوق الآن'],
                'image_path' => $image['path'],
                'image_width' => $image['width'],
                'image_height' => $image['height'],
                'mobile_image_path' => $mobile['path'],
                'mobile_image_width' => $mobile['width'],
                'mobile_image_height' => $mobile['height'],
                'link_url' => $link,
                'sort_order' => $sort,
                'is_active' => true,
            ]);
            $missing--;
        }
    }
}
