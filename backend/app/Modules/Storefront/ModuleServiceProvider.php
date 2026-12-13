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
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductVariant;
use App\Modules\Catalog\Models\VariantOverride;
use App\Modules\Catalog\Services\Vendor\StoreTaxonomyReader;
use App\Modules\Commerce\Events\OrderCancelled;
use App\Modules\Commerce\Events\OrderPaid;
use App\Modules\Commerce\Events\OrderPlaced;
use App\Modules\Commerce\Events\PromotionsChanged;
use App\Modules\Engagement\Events\ReviewModerated;
use App\Modules\Engagement\Events\ReviewSubmitted;
use App\Modules\Engagement\Models\ProductReview;
use App\Modules\Inventory\Events\StockChanged;
use App\Modules\Inventory\Events\StoreStockChanged;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\Events\TenantProvisioned;
use App\Modules\Platform\Models\Domain;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Shipping\Models\FixedShippingCost;
use App\Modules\Storefront\Console\DemoStoreCommand;
use App\Modules\Storefront\Console\QaStoresCommand;
use App\Modules\Storefront\Console\RefreshBannerArtCommand;
use App\Modules\Storefront\Console\ReindexFlashBoundariesCommand;
use App\Modules\Storefront\Console\ReindexProductIndexCommand;
use App\Modules\Storefront\Console\StorefrontPerfCommand;
use App\Modules\Storefront\Console\SyncStoreMenusCommand;
use App\Modules\Storefront\Console\SyncStorePagesCommand;
use App\Modules\Storefront\Console\ThemeDocsCommand;
use App\Modules\Storefront\Http\Middleware\ApplyCustomThemeSecurityHeaders;
use App\Modules\Storefront\Http\Middleware\EnsureStoreAvailable;
use App\Modules\Storefront\Jobs\FanOutProductReindex;
use App\Modules\Storefront\Listeners\EnsureStorePages;
use App\Modules\Storefront\Listeners\QueueProductReindex;
use App\Modules\Storefront\Models\StoreMenuColumn;
use App\Modules\Storefront\Models\StoreMenuLink;
use App\Modules\Storefront\Policies\StoreMenuPolicy;
use App\Modules\Storefront\Repositories\Contracts\BannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\CustomThemeRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\HiddenBannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreBannerRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreLayoutRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuColumnRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreMenuLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorePageRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StoreSocialLinkRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\ThemeRepositoryContract;
use App\Modules\Storefront\Repositories\Eloquent\BannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\CustomThemeRepository;
use App\Modules\Storefront\Repositories\Eloquent\HiddenBannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\ProductIndexRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreBannerRepository;
use App\Modules\Storefront\Repositories\Eloquent\StorefrontCatalogRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreLayoutRepository;
use App\Modules\Storefront\Repositories\Eloquent\StoreMenuColumnRepository;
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
use App\Modules\Storefront\Support\ProductIndexQueue;
use App\Modules\Storefront\Support\StoreCanonicalUrl;
use App\Modules\Storefront\Support\ThemeReviewBadgeCounter;
use App\Shared\Modules\ModuleServiceProvider as BaseModuleServiceProvider;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use App\Shared\Routing\ModuleRouteRegistry;
use App\Shared\Routing\Surface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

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
        ProductIndexRepositoryContract::class => ProductIndexRepository::class,
        BannerRepositoryContract::class => BannerRepository::class,
        StoreBannerRepositoryContract::class => StoreBannerRepository::class,
        HiddenBannerRepositoryContract::class => HiddenBannerRepository::class,
        StorePageRepositoryContract::class => StorePageRepository::class,
        StoreLayoutRepositoryContract::class => StoreLayoutRepository::class,
        StoreMenuLinkRepositoryContract::class => StoreMenuLinkRepository::class,
        StoreMenuColumnRepositoryContract::class => StoreMenuColumnRepository::class,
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

        // System CMS pages for every new store (sf-data); its footer menus are seeded on first use (StoreMenuService::ensureDefaults()).
        Event::listen(TenantProvisioned::class, EnsureStorePages::class);

        // Store design › Menus: store.menus.view / store.menus.manage.
        Gate::policy(StoreMenuColumn::class, StoreMenuPolicy::class);
        Gate::policy(StoreMenuLink::class, StoreMenuPolicy::class);
        // Storefront product index (decision #224): every change reindexes only the products it touches.
        Event::listen(PromotionsChanged::class, [QueueProductReindex::class, 'promotions']);
        Event::listen([BadgesChanged::class, LabelsChanged::class], [QueueProductReindex::class, 'badgesOrLabels']);
        Event::listen(StoreProductsChanged::class, [QueueProductReindex::class, 'storeProducts']);
        Event::listen([ProductUpdated::class, StockChanged::class], [QueueProductReindex::class, 'centralProduct']);
        Event::listen(StoreStockChanged::class, [QueueProductReindex::class, 'storeStock']);
        Event::listen([OrderPlaced::class, OrderPaid::class, OrderCancelled::class], [QueueProductReindex::class, 'order']);
        Event::listen([ReviewSubmitted::class, ReviewModerated::class], [QueueProductReindex::class, 'review']);
        Event::listen(CatalogImportFinished::class, static fn () => ProductIndex::bump());
        $this->reindexOnModelChanges();

        // Data on product cards written without a catalog event (categories, attributes, approved edit
        // requests, reviews): any write refreshes the taxonomy snapshot of the store it was made in, or of every store.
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
            $this->commands([SyncStorePagesCommand::class, SyncStoreMenusCommand::class, DemoStoreCommand::class, QaStoresCommand::class, RefreshBannerArtCommand::class, ThemeDocsCommand::class, StorefrontPerfCommand::class, ReindexProductIndexCommand::class, ReindexFlashBoundariesCommand::class]);
        }

        // Flash sales that start / end re-price only their products (decision #224).
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(ReindexFlashBoundariesCommand::class)->everyMinute()->name('storefront:reindex-flash')->withoutOverlapping(5)->onOneServer();
        });
    }

    /**
     * Saves that change what a product card shows, written without a domain event: the products
     * concerned are reindexed after the request (store edits), or every store's (platform edits).
     */
    private function reindexOnModelChanges(): void
    {
        $tenantId = static fn (): ?int => tenancy()->initialized ? (int) tenant()?->getTenantKey() : null;
        $product = static function (StoreProduct $product) use ($tenantId): void {
            if (($id = $tenantId()) !== null) {
                ProductIndexQueue::touch($id, [(int) $product->id]);
            }
        };
        $variant = static function (StoreProductVariant $variant) use ($tenantId): void {
            if (($id = $tenantId()) !== null) {
                ProductIndexQueue::touch($id, [(int) $variant->store_product_id]);
            }
        };
        $override = static function (ProductOverride|VariantOverride $override) use ($tenantId): void {
            if (($id = $tenantId()) !== null) {
                ProductIndexQueue::touch($id, app(StorefrontCatalogRepositoryContract::class)->idsForCentral([(int) $override->product_id]));
            }
        };
        $review = static function (ProductReview $review) use ($tenantId): void {
            if (($id = $tenantId()) !== null) {
                ProductIndexQueue::touch($id, [(int) $review->store_product_id]);
            }
        };
        $option = static fn (AttributeOption $option) => FanOutProductReindex::dispatch(null, false, [], null, (int) $option->attribute_id)->delay(now()->addSeconds(30));
        $shipping = static fn () => ProductIndexQueue::store(null);

        foreach ([[StoreProduct::class, $product], [StoreProductVariant::class, $variant], [ProductOverride::class, $override], [VariantOverride::class, $override], [ProductReview::class, $review], [AttributeOption::class, $option], [FixedShippingCost::class, $shipping]] as [$model, $callback]) {
            $model::saved($callback);
            $model::deleted($callback);
        }

        // Store markup or selling countries: every product of the store; a country switched on / off: every store.
        Tenant::updated(static function (Tenant $tenant): void {
            if ($tenant->wasChanged(['profit_percent_bps', 'selling_country_ids'])) {
                ProductIndexQueue::store((int) $tenant->getTenantKey());
            }
        });
        Country::updated(static function (Country $country): void {
            if ($country->wasChanged('is_active')) {
                ProductIndexQueue::store(null);
            }
        });
    }
}
