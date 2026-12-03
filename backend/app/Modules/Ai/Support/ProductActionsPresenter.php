<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Enums\SocialTone;
use App\Modules\Ai\Services\Product\ProductAiRunService;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use Throwable;

/**
 * View data of the product action modals opened from the product card ⋯ menu and the
 * product page header (decision #218): the product header strip, each tool's provider
 * state (disabled with the reason, decision #187), its own monthly run quota line and
 * History count. Every URL respects imported (catalog.products.*) vs own
 * (catalog.own-products.*) products.
 */
class ProductActionsPresenter
{
    public function __construct(
        private readonly StoreCatalogReader $reader,
        private readonly StoreProductPricingService $pricing,
        private readonly CountryRepositoryContract $countries,
        private readonly AiQuotaService $quota,
        private readonly ProductAiRunService $runs,
        private readonly ProductAiTranslationService $translations,
        private readonly AiClientFactory $clients,
    ) {}

    /**
     * Header strip: image, name, SKU, door price, variants.
     *
     * @return array{name: string, image: string|null, sku: string|null, price: string|null, variants: int}
     */
    public function header(StoreProduct $product): array
    {
        $view = $this->reader->view($this->reader->load($product));
        $price = null;

        try {
            $price = $view->isOwn() ? $this->pricing->ownPrice($product)->format() : $this->pricing->cheapestRow($product)?->price->format();
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'name' => $view->name,
            'image' => $view->thumbImageUrl() ?? $view->cardImageUrl(),
            'sku' => $view->sku,
            'price' => $price,
            'variants' => count($view->variants),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function social(StoreProduct $product): array
    {
        $prefix = self::prefix($product);
        $status = $this->quota->toolStatus(AiFeature::SocialPost, self::tenantId());

        return [
            'unavailable' => AiActions::reason(AiAction::SocialCaption),
            'image_unavailable' => AiActions::reason(AiAction::SocialImage),
            'platforms' => SocialPlatform::options(),
            'tones' => SocialTone::options(),
            'languages' => $this->translations->storeLanguages(),
            'provider' => $this->providerLine([AiAction::SocialCaption, AiAction::SocialImage]),
            'quota' => $status?->toClient(),
            'history_count' => $this->runs->count($product, AiRunKind::Social),
            'history_days' => $this->runs->retentionDays(AiRunKind::Social),
            'urls' => [
                'index' => vendor_route($prefix.'ai-social.index', ['product' => $product->id]),
                'generate' => vendor_route($prefix.'ai-social', ['product' => $product->id]),
                'history' => vendor_route($prefix.'ai-history', ['product' => $product->id, 'kind' => AiRunKind::Social->value]),
                'cancel' => vendor_route($prefix.'ai-history.cancel', ['product' => $product->id, 'kind' => AiRunKind::Social->value]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function price(StoreProduct $product): array
    {
        $prefix = self::prefix($product);
        $tenant = tenant();
        $countries = $this->countries->query()->whereKey(array_map('intval', (array) ($tenant->selling_country_ids ?? [])))->get()
            ->mapWithKeys(static fn ($country): array => [$country->id => (string) $country->name])->all();
        $status = $this->quota->toolStatus(AiFeature::PriceFinder, self::tenantId());

        return [
            'unavailable' => AiActions::reason(...AiActions::priceFinder()) ?? ($countries === [] ? (string) __('ai::tools.price_finder.no_countries') : null),
            'countries' => $countries,
            'provider' => $this->providerLine(AiActions::priceFinder()),
            'quota' => $status?->toClient(),
            'history_count' => $this->runs->count($product, AiRunKind::Price),
            'history_days' => $this->runs->retentionDays(AiRunKind::Price),
            'can_apply' => ! $product->isOwn(),
            'urls' => [
                'overview' => vendor_route($prefix.'ai-price.overview', ['product' => $product->id]),
                'fetch' => vendor_route($prefix.'ai-price.batch', ['product' => $product->id]),
                'plan' => vendor_route($prefix.'ai-price.plan', ['product' => $product->id]),
                'apply' => vendor_route($prefix.'ai-price.apply', ['product' => $product->id]),
                'history' => vendor_route($prefix.'ai-history', ['product' => $product->id, 'kind' => AiRunKind::Price->value]),
                'cancel' => vendor_route($prefix.'ai-history.cancel', ['product' => $product->id, 'kind' => AiRunKind::Price->value]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function translate(StoreProduct $product): array
    {
        $prefix = $product->isOwn() ? 'catalog.own-products.ai-translate.' : 'catalog.products.ai-translate.';
        $languages = $this->translations->storeLanguages();
        $overview = $this->translations->overview($product);
        $sources = array_values(array_intersect(ProductAiTranslationService::CORE, array_keys($languages)));

        return [
            'unavailable' => AiActions::reason(AiAction::ProductTranslation),
            'languages' => $languages,
            'targets' => array_intersect_key($languages, $overview['languages']),
            'overview' => $overview,
            'sources' => array_intersect_key($languages, array_flip($sources !== [] ? $sources : $overview['sources'])),
            'source' => in_array('en', $sources, true) ? 'en' : ($sources[0] ?? 'en'),
            'groups' => array_keys(ProductAiTranslationService::GROUPS),
            'terms' => $this->translations->protectedTerms($product),
            'provider' => $this->providerLine([AiAction::ProductTranslation]),
            'can_settings' => (bool) auth('vendor')->user()?->can('settings.languages.view'),
            'urls' => [
                'preview' => vendor_route($prefix.'preview', ['product' => $product->id]),
                'apply' => vendor_route($prefix.'apply', ['product' => $product->id]),
            ],
        ];
    }

    public static function prefix(StoreProduct $product): string
    {
        return $product->isOwn() ? 'catalog.own-products.' : 'catalog.products.';
    }

    /**
     * "OpenAI · gpt-… " line of the provider that would run the actions (read through the
     * capability layer only).
     *
     * @param  list<AiAction>  $actions
     */
    private function providerLine(array $actions): ?string
    {
        try {
            $labels = [];

            foreach ($actions as $action) {
                $labels[] = $this->clients->providerFor($action)->label();
            }

            return implode(' · ', array_values(array_unique($labels)));
        } catch (Throwable) {
            return null;
        }
    }

    private static function tenantId(): int
    {
        return (int) tenant()?->getTenantKey();
    }
}
