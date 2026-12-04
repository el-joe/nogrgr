<?php

namespace App\Modules\Storefront;

use App\Modules\Catalog\Events\BadgesChanged;
use App\Modules\Catalog\Events\CatalogImportFinished;
use App\Modules\Catalog\Events\LabelsChanged;
use App\Modules\Catalog\Events\ProductUpdated;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\AttributeOption;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\ProductOverride;
use App\Modules\Catalog\Models\StoreCategory;
use App\Modules\Catalog\Models\VariantOverride;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyReader;
use App\Modules\Commerce\Events\PromotionsChanged;
use App\Modules\Engagement\Models\ProductReview;
use App\Modules\Platform\Events\TenantProvisioned;
use App\Modules\Platform\Models\Domain;
use App\Modules\Storefront\Console\DemoStoreCommand;
use App\Modules\Storefront\Console\QaStoresCommand;
use App\Modules\Storefront\Console\RefreshBannerArtCommand;
use App\Modules\Storefront\Console\StorefrontPerfCommand;
use App\Modules\Storefront\Console\SyncStorePagesCommand;
use App\Modules\Storefront\Console\ThemeDocsCommand;
use App\Modules\Storefront\Console\WarmProductIndexCommand;
use App\Modules\Storefront\Http\Middleware\ApplyCustomThemeSecurityHeaders;
use App\Modules\Storefront\Http\Middleware\EnsureStoreAvailable;
use App\Modules\Storefront\Listeners\EnsureStorePages;
use App\Modules\Storefront\Listeners\ForgetProductIndex;
use App\Modules\Storefront\Listeners\ForgetProductIndexOnCatalogChange;
use App\Modules\Storefront\Repositories\Contracts\BannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\CustomThemeRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\HiddenBannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreBannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreLayoutRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorePageRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreSocialLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\ThemeRepositoryContract;
use App\Modules\Storefront\Repositories\Eloquent\BannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\CustomThemeRepository;
use App\Modules\Storefront\Repositories\Eloquent\HiddenBannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreBannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\StorefrontCatalogRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreLayoutRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreMenuLinkRepository;
use App\Modules\Storefront\Repositories\Eloquent\StorePageRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreSocialLinkRepository;
use App\Modules\Storefront\Repositories\Eloquent\ThemeRepository;
use App\Modules\Storefront\Services\Appearance\StorefrontAppearance;
use App\Modules\Storefront\Services\Catalog\BadgeSections;
use App\Modules\Storefront\Services\Catalog\BadgeShelves;
use App\Modules\Storefront\Services\Catalog\CategoryCatalog;
use App\Modules\Storefront\Services\Catalog\LabelValues;
use App\Modules\Storefront\Services\Catalog\ProductCards;
use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Modules\Storefront\Services\Catalog\ProductListing;
use App\Modules\Storefront\Services\CustomThemes\CustomThemePackageStore;
use App\Modules\Storefront\Services\CustomThemes\CustomTwigThemeRenderer;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Services\Themes\ThemePageService;
use App\Modules\Storefront\Support\CustomThemes\CustomThemeCsp;
use App\Modules\Storefront\Support\StoreCanonicalUrl;
use App\Modules\Storefront\Support\ThemeReviewBadgeCounter;
use App\Shared\Modules\ModuleServiceProvider as BaseModuleServiceProvider;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use App\Shared\Routing\ModuleRouteRegistry;
use App\Shared\Routing\Surface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /**
     * Repository contract => Eloquent implementation.
     *
     * @var array<class-string, class-string>
     */
    public $bindings = [
        ThemeRepositoryContract::class => ThemeRepository::class,
        StorefrontCatalogRepositoryContract::class => StorefrontCatalogRepository::class,
        BannerRepositoryContract::class => BannerRepository::class,
        StoreBannerRepositoryContract::class => StoreBannerRepository::class,
        HiddenBannerRepositoryContract::class => HiddenBannerRepository::class,
        StorePageRepositoryContract::class => StorePageRepository::class,
        StoreLayoutRepositoryContract::class => StoreLayoutRepository::class,
        StoreMenuLinkRepositoryContract::class => StoreMenuLinkRepository::class,
        StoreSocialLinkRepositoryContract::class => StoreSocialLinkRepository::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->tag([ThemeReviewBadgeCounter::class], PanelBadgeCounter::TAG);

        // One storefront context per request (country, currency, theme).
        $this->app->scoped(StorefrontContext::class);

        // Catalog read model memoised per request (sf-catalog).
        $this->app->scoped(ProductIndex::class);
        $this->app->scoped(CategoryCatalog::class);
        $this->app->scoped(BadgeShelves::class);
        $this->app->scoped(BadgeSections::class);
        $this->app->scoped(LabelValues::class);
        $this->app->scoped(ProductListing::class);
        $this->app->scoped(ProductCards::class);

        // Storefront and Store API requests read the store taxonomy snapshot (13 queries) from the cache, keyed
        // by the product index version so every ProductIndex::bump() refreshes it; panels keep reading it live.
        $this->app->afterResolving(StoreTaxonomyReader::class, static function (StoreTaxonomyReader $reader): void {
            $reader->cacheSnapshot(static fn (): ?string => request()->routeIs('storefront.*', 'store-api.*') ? ProductIndex::versionedKey('taxonomy:v1') : null, ProductIndex::TTL);
        });

        // Store appearance read model (promo bar, links, fonts) memoised per request (VEN-034).
        $this->app->scoped(StorefrontAppearance::class);

        // Vendor themes page model (memoises catalogue + store setting) once per request.
        $this->app->scoped(ThemePageService::class);

        // Custom Twig themes (decision #121): one CSP nonce, one compiled environment and
        // one live-version lookup per request.
        $this->app->scoped(CustomThemeCsp::class);
        $this->app->scoped(CustomTwigThemeRenderer::class);
        $this->app->scoped(CustomThemePackageStore::class);
        $this->app->scoped(CustomThemeRepositoryContract::class, CustomThemeRepository::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Vendor › Pages / Appearance / Tracking pixels and the storefront appearance stylesheet (VEN-033/034/083).
        $registry = $this->app->make(ModuleRouteRegistry::class);
        $registry->add(Surface::Vendor, $this->modulePath('routes/vendor-appearance.php'));
        $registry->add(Surface::Storefront, $this->modulePath('routes/storefront-appearance.php'));

        // Custom Twig themes (VEN-036, ADM-089, SF-ALL-006, decision #121).
        $registry->add(Surface::Vendor, $this->modulePath('routes/vendor-custom-themes.php'));
        $registry->add(Surface::Admin, $this->modulePath('routes/admin-custom-themes.php'));
        $registry->add(Surface::Storefront, $this->modulePath('routes/storefront-custom-themes.php'));

        // Page builder (VEN-032, decision #117 b).
        $registry->add(Surface::Vendor, $this->modulePath('routes/vendor-page-builder.php'));

        // Theme catalogue admin (ADM-086 / 087 / 088, decisions #119 / #120).
        $registry->add(Surface::Admin, $this->modulePath('routes/admin-themes.php'));

        $this->app['router']->pushMiddlewareToGroup('web', ApplyCustomThemeSecurityHeaders::class);

        // System CMS pages for every new store (sf-data).
        Event::listen(TenantProvisioned::class, EnsureStorePages::class);
        Event::listen(PromotionsChanged::class, ForgetProductIndex::class);
        Event::listen([BadgesChanged::class, LabelsChanged::class, StoreProductsChanged::class, ProductUpdated::class], ForgetProductIndexOnCatalogChange::class);
        Event::listen(CatalogImportFinished::class, static fn () => ProductIndex::bump());

        // Data on product cards written without a catalog event (categories, attributes, approved edit
        // requests, reviews): any write refreshes the index of the store it was made in, or of every store.
        $forget = static fn () => ProductIndex::bump(tenancy()->initialized ? (int) tenant()?->getTenantKey() : null);

        $forgetHost = static fn (Domain $domain) => StoreCanonicalUrl::forget($domain->tenant_id);
        Domain::saved($forgetHost);
        Domain::deleted($forgetHost);

        foreach ([Category::class, Attribute::class, AttributeOption::class, StoreCategory::class, ProductOverride::class, VariantOverride::class, ProductReview::class] as $model) {
            $model::saved($forget);
            $model::deleted($forget);
        }

        // Not-launched / suspended store gate for `storefront.*` routes (sf-checkout).
        $this->app['router']->pushMiddlewareToGroup('web', EnsureStoreAvailable::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncStorePagesCommand::class, DemoStoreCommand::class, QaStoresCommand::class, RefreshBannerArtCommand::class, ThemeDocsCommand::class, StorefrontPerfCommand::class, WarmProductIndexCommand::class]);
        }

        // Keeps a product index build of every store readable (STALE_TTL 24 h): idle stores never make a shopper wait.
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(WarmProductIndexCommand::class)->twiceDaily(3, 15)->name('storefront:warm-index')->onOneServer();
        });
    }
}
