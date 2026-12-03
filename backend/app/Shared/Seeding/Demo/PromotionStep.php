<?php

namespace App\Shared\Seeding\Demo;

use App\Modules\Commerce\Enums\CouponType;
use App\Modules\Commerce\Enums\PromotionScope;
use App\Modules\Commerce\Models\Coupon;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Services\Promotions\FlashSaleService;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Models\Banner;
use App\Modules\Storefront\Services\Banners\BannerImageStore;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Central promotions every store inherits (decision #65): hero / side / promo banners,
 * flash sales (with art and products), coupons of every type and state, and the
 * product badge lists (New in, Best selling, ...). Keyed by banner image name, flash
 * sale title and coupon code, so a re-run adds nothing twice.
 */
final class PromotionStep
{
    /**
     * Hero slides: image key prefix => [title en, ar, subtitle en, ar, cta en, ar, category slug].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string}>
     */
    public const HEROES = [
        'hero-lifestyle-1' => ['New season fashion', 'أزياء الموسم الجديد', 'Fresh styles for every day', 'أناقة جديدة لكل يوم', 'Shop fashion', 'تسوق الأزياء', 'womens-fashion'],
        'hero-tech-1' => ['Upgrade your tech', 'طوّر تقنياتك', 'Phones, laptops and audio', 'هواتف وحواسيب وصوتيات', 'Shop electronics', 'تسوق الإلكترونيات', 'electronics'],
        'hero-home-1' => ['Make your home yours', 'اجعل منزلك أجمل', 'Furniture and decor you will love', 'أثاث وديكور ستحبه', 'Shop home', 'تسوق المنزل', 'home-furniture'],
        'hero-market-1' => ['Everything in one place', 'كل شيء في مكان واحد', 'Daily deals across all categories', 'عروض يومية في كل الأقسام', 'Start shopping', 'ابدأ التسوق', 'grocery'],
        'hero-lifestyle-2' => ['Modest and modern', 'احتشام وعصرية', 'Elegant looks for every occasion', 'إطلالات أنيقة لكل مناسبة', 'Shop now', 'تسوق الآن', 'womens-fashion'],
        'hero-tech-2' => ['Play without limits', 'العب بلا حدود', 'Consoles, controllers and more', 'أجهزة ألعاب ويد تحكم وأكثر', 'Shop gaming', 'تسوق الألعاب', 'gaming'],
    ];

    /** @var array<string, array{0: string, 1: string, 2: string}> key => [title en, ar, category slug] */
    public const SIDES = [
        'side-1' => ['Smartphones and earbuds', 'هواتف وسماعات', 'electronics'],
        'side-2' => ['Sneakers and bags', 'أحذية وحقائب', 'bags-luggage'],
        'side-3' => ['Comfort for your living room', 'راحة لغرفة معيشتك', 'home-furniture'],
        'side-4' => ['Skincare essentials', 'أساسيات العناية بالبشرة', 'beauty'],
        'side-5' => ['Gaming gear', 'معدات الألعاب', 'gaming'],
        'side-6' => ['Fresh groceries', 'بقالة طازجة', 'grocery'],
    ];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> key => [title en, ar, sub en, ar, category slug] */
    public const PROMOS = [
        'promo-1' => ['Gifts for every occasion', 'هدايا لكل مناسبة', 'Find the perfect present', 'اعثر على الهدية المثالية', 'gifts-occasions'],
        'promo-2' => ['Big basket savings', 'وفّر في سلة التسوق', 'Everyday prices that stay low', 'أسعار يومية تبقى منخفضة', 'grocery'],
        'promo-3' => ['Deals of the week', 'عروض الأسبوع', 'Limited time offers', 'عروض لفترة محدودة', 'electronics'],
        'promo-4' => ['Watches and accessories', 'ساعات وإكسسوارات', 'Details that make the look', 'تفاصيل تصنع الإطلالة', 'jewelry-watches'],
        'promo-5' => ['Ready for the outdoors', 'جاهز للطبيعة', 'Camping, cycling and fitness', 'تخييم ودراجات ولياقة', 'sports-fitness'],
        'promo-6' => ['Cook like a chef', 'اطبخ كالمحترفين', 'Appliances and cookware', 'أجهزة وأدوات طبخ', 'kitchen-dining'],
    ];

    public function __construct(private readonly DemoContext $ctx) {}

    public function run(): void
    {
        $this->ctx->start('Central banners, flash sales, coupons, badges', 4);
        $banners = $this->banners();
        $this->ctx->advance();
        $flash = $this->flashSales();
        $this->ctx->advance();
        $coupons = $this->coupons();
        $this->ctx->advance();
        $badges = $this->badges();
        $this->ctx->advance();
        $this->ctx->finish();

        $this->ctx->stat('central banners added', $banners);
        $this->ctx->stat('flash sales added', $flash);
        $this->ctx->stat('coupons added', $coupons);
        $this->ctx->stat('badge assignments added', $badges);
    }

    private function banners(): int
    {
        $store = app(BannerImageStore::class);
        $added = 0;
        $sort = 1;

        foreach (self::HEROES as $key => [$titleEn, $titleAr, $subEn, $subAr, $ctaEn, $ctaAr, $category]) {
            $added += $this->banner($store, BannerPlacement::HomeHero, $key, $key.'-desktop', $key.'-phone', ['en' => $titleEn, 'ar' => $titleAr], ['en' => $subEn, 'ar' => $subAr], ['en' => $ctaEn, 'ar' => $ctaAr], '/category/'.$category, $sort++);
        }

        foreach (self::SIDES as $key => [$titleEn, $titleAr, $category]) {
            $added += $this->banner($store, BannerPlacement::HomeSide, $key, $key, null, ['en' => $titleEn, 'ar' => $titleAr], null, ['en' => 'Shop now', 'ar' => 'تسوق الآن'], '/category/'.$category, $sort++);
        }

        foreach (self::PROMOS as $key => [$titleEn, $titleAr, $subEn, $subAr, $category]) {
            $added += $this->banner($store, BannerPlacement::HomePromo, $key, $key, null, ['en' => $titleEn, 'ar' => $titleAr], ['en' => $subEn, 'ar' => $subAr], ['en' => 'Discover', 'ar' => 'اكتشف'], '/category/'.$category, $sort++);
        }

        return $added;
    }

    /**
     * @param  array<string, string>  $title
     * @param  array<string, string>|null  $subtitle
     * @param  array<string, string>  $cta
     */
    private function banner(BannerImageStore $store, BannerPlacement $placement, string $key, string $desktop, ?string $phone, array $title, ?array $subtitle, array $cta, string $link, int $sort): int
    {
        $name = 'demo-'.$key;

        if (! $this->ctx->pack->has('banners/'.$desktop.'.avif') || Banner::query()->where('image_path', BannerImageStore::DIRECTORY.'/'.$name.'.avif')->exists()) {
            return 0;
        }

        $image = $store->storeLocal($this->ctx->pack->absolute('banners/'.$desktop.'.avif'), ImagePlacement::Banner, $name);
        $mobile = $phone !== null && $this->ctx->pack->has('banners/'.$phone.'.avif')
            ? $store->storeLocal($this->ctx->pack->absolute('banners/'.$phone.'.avif'), ImagePlacement::BannerMobile, $name.'-mobile')
            : null;

        Banner::query()->create([
            'placement' => $placement, 'title' => $title, 'subtitle' => $subtitle, 'cta_label' => $cta,
            'image_path' => $image['path'], 'image_width' => $image['width'], 'image_height' => $image['height'],
            'mobile_image_path' => $mobile['path'] ?? null, 'mobile_image_width' => $mobile['width'] ?? null, 'mobile_image_height' => $mobile['height'] ?? null,
            'link_url' => $link, 'sort_order' => $sort, 'is_active' => true, 'store_scope' => PromotionScope::AllStores,
        ]);

        return 1;
    }

    private function flashSales(): int
    {
        $definitions = [
            ['Electronics flash sale', 'تخفيضات سريعة على الإلكترونيات', 25, ['electronics', 'gaming', 'office-tech'], -3, 5],
            ['Fashion flash sale', 'تخفيضات سريعة على الأزياء', 30, ['womens-fashion', 'mens-fashion', 'bags-luggage'], -1, 3],
            ['Home and kitchen flash sale', 'تخفيضات سريعة للمنزل والمطبخ', 20, ['home-furniture', 'kitchen-dining', 'home-appliances'], -2, 9],
            ['Weekend beauty flash sale', 'تخفيضات نهاية الأسبوع للجمال', 35, ['beauty', 'health-personal-care'], 2, 4],
        ];
        $optimizer = app(ImageOptimizer::class);
        $added = 0;

        foreach ($definitions as $index => [$titleEn, $titleAr, $percent, $parents, $startDays, $endDays]) {
            $existing = FlashSale::query()->where('title->en', $titleEn)->first();

            if ($existing instanceof FlashSale) {
                if ($existing->products()->doesntExist()) {
                    $existing->products()->sync($this->saleProducts($parents, $index));
                }

                continue;
            }

            $banner = [];
            $file = 'banners/flash-'.($index + 1).'.avif';

            if ($this->ctx->pack->has($file)) {
                $stored = $optimizer->storeLocal($this->ctx->pack->absolute($file), FlashSaleService::BANNER_DIRECTORY, 'public', ImagePlacement::FlashSale, 'demo-flash-'.($index + 1));
                $banner = ['banner_path' => $stored->path, 'banner_width' => $stored->width, 'banner_height' => $stored->height];
            }

            $sale = FlashSale::query()->create([
                'title' => ['en' => $titleEn, 'ar' => $titleAr], 'discount_percentage' => $percent,
                'starts_at' => now()->addDays($startDays)->startOfHour(), 'ends_at' => now()->addDays($endDays)->endOfHour(),
                'is_active' => true, 'store_scope' => PromotionScope::AllStores, ...$banner,
            ]);
            $sale->products()->sync($this->saleProducts($parents, $index));
            $added++;
        }

        return $added;
    }

    /**
     * @param  list<string>  $parents  parent category slugs
     * @return list<int>
     */
    private function saleProducts(array $parents, int $index): array
    {
        return DB::table('products')->join('category_product', 'category_product.product_id', '=', 'products.id')
            ->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->leftJoin('categories as parents', 'parents.id', '=', 'categories.parent_id')
            ->where('products.external_source', CatalogStep::SOURCE)
            ->where(fn ($query) => $query->whereIn('parents.slug', $parents)->orWhereIn('categories.slug', $parents))
            ->orderByRaw('crc32(concat(products.slug, ?))', ['f'.$index])->limit(24)->pluck('products.id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
    }

    private function coupons(): int
    {
        $coupons = [
            ['WELCOME10', 'Welcome 10% off your first order', CouponType::Percentage, ['percentage' => 10, 'first_order_only' => true], -30, 365],
            ['SAVE15', '15% off orders over $100 (up to $50)', CouponType::Percentage, ['percentage' => 15, 'min_spend_minor' => Money::of(100)->minor, 'max_discount_minor' => Money::of(50)->minor], -10, 60],
            ['TAKE20', '$20 off orders over $120', CouponType::Fixed, ['amount_minor' => Money::of(20)->minor, 'min_spend_minor' => Money::of(120)->minor, 'per_customer_limit' => 3], -10, 90],
            ['FREESHIP', 'Free shipping over $50', CouponType::FreeShipping, ['min_spend_minor' => Money::of(50)->minor], -5, 120],
            ['VIP25', 'VIP 25% off (limited uses)', CouponType::Percentage, ['percentage' => 25, 'max_discount_minor' => Money::of(100)->minor, 'usage_limit' => 200, 'per_customer_limit' => 1], -2, 30],
            ['SPRING30', 'Upcoming spring 30% sale', CouponType::Percentage, ['percentage' => 30, 'max_discount_minor' => Money::of(150)->minor], 14, 45],
            ['EXPIRED5', 'Expired $5 coupon', CouponType::Fixed, ['amount_minor' => Money::of(5)->minor], -60, -10],
        ];
        $added = 0;

        foreach ($coupons as [$code, $name, $type, $values, $startDays, $endDays]) {
            if (Coupon::query()->where('code', $code)->exists()) {
                continue;
            }

            Coupon::query()->create([
                'code' => $code, 'name' => $name, 'type' => $type, 'starts_at' => now()->addDays($startDays), 'ends_at' => now()->addDays($endDays),
                'is_active' => true, 'store_scope' => PromotionScope::AllStores, 'first_order_only' => false, 'min_spend_minor' => 0, ...$values,
            ]);
            $added++;
        }

        return $added;
    }

    private function badges(): int
    {
        $products = DB::table('products')->where('external_source', CatalogStep::SOURCE)->where('status', 'published');

        if ((clone $products)->doesntExist()) {
            return 0;
        }

        $badges = DB::table('product_badges')->pluck('id', 'type')->all();
        $assigned = DB::table('product_badge_product')->join('products', 'products.id', '=', 'product_badge_product.product_id')->where('products.external_source', CatalogStep::SOURCE)->exists();

        if ($assigned) {
            return 0;
        }

        $added = 0;
        $now = now();

        foreach (['new_in' => 'published_at desc', 'best_selling' => 'sold_count desc', 'featured' => 'crc32(slug)', 'recommended' => 'crc32(concat(slug, "r"))', 'trending_now' => 'crc32(concat(slug, "t"))'] as $type => $order) {
            if (! isset($badges[$type])) {
                continue;
            }

            $ids = (clone $products)->orderByRaw($order)->limit(24)->pluck('id');
            $rows = $ids->values()->map(fn (mixed $id, int $position): array => ['product_badge_id' => $badges[$type], 'product_id' => (int) $id, 'country_id' => 0, 'sort_order' => $position, 'created_at' => $now, 'updated_at' => $now])->all();
            DB::table('product_badge_product')->insert($rows);
            $added += count($rows);
        }

        return $added;
    }
}
