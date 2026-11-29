<?php

namespace App\Modules\Storefront\Database\Seeders;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Enums\BannerPlacement;
use App\Modules\Storefront\Models\StoreBanner;
use App\Modules\Storefront\Services\Banners\BannerCatalog;
use App\Modules\Storefront\Services\Banners\BannerImageStore;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo banners of the Souqify home (Figma 1:72835) for one store: two beside the hero
 * (`home.side`, 932 × 576) and the promo pair (`home.promo`, 1340 × 618). Store (tenant) banners
 * only; a placement is only topped up to two (central + store banners count), so existing
 * banners are never changed or duplicated.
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
            'souqify-side-1' => ['Gift ideas', 'أفكار للهدايا', 'New this week', 'جديد هذا الأسبوع', '/new-in'],
            'souqify-side-2' => ['Style picks', 'اختيارات مميزة', 'Limited offers', 'عروض لفترة محدودة', '/offers'],
        ],
        'home.promo' => [
            'souqify-promo-1' => ['New technology', 'تقنيات جديدة', 'Just landed', 'وصل حديثًا', '/new-in'],
            'souqify-promo-2' => ['Deals of the week', 'عروض الأسبوع', 'Save more today', 'وفّر أكثر اليوم', '/offers'],
        ],
    ];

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
            foreach (self::BANNERS as $placement => $banners) {
                $this->topUp(BannerPlacement::from($placement), $banners);
            }
        });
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

            if ($missing <= 0 || StoreBanner::query()->where('image_path', BannerImageStore::DIRECTORY.'/'.$file.'.webp')->exists()) {
                continue;
            }

            $image = $images->storeLocal(base_path(DemoStoreSeeder::IMAGE_DIRECTORY.'/'.$file.'.webp'));

            StoreBanner::query()->create([
                'placement' => $placement,
                'title' => ['en' => $titleEn, 'ar' => $titleAr],
                'subtitle' => ['en' => $subtitleEn, 'ar' => $subtitleAr],
                'cta_label' => ['en' => 'Shop now', 'ar' => 'تسوق الآن'],
                'image_path' => $image['path'],
                'image_width' => $image['width'],
                'image_height' => $image['height'],
                'link_url' => $link,
                'sort_order' => $sort,
                'is_active' => true,
            ]);
            $missing--;
        }
    }
}
