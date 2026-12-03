<?php

namespace App\Modules\Ai\Support;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Repositories\Contracts\StoreProductPriceDataRepositoryContract;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;

/**
 * View data of the product AI tools (VEN-010b price data / VEN-010c social posts) on a
 * product page: null when the staff member cannot manage the product. Each tool carries
 * `unavailable` — the reason its button is disabled while its provider cannot run
 * (decision #187) — so the tools stay visible and never fail on click.
 */
class ProductAiToolsPresenter
{
    public function __construct(
        private readonly AiQuotaService $quota,
        private readonly ProductAiTranslationService $languages,
        private readonly CountryRepositoryContract $countries,
        private readonly StoreProductPriceDataRepositoryContract $prices,
        private readonly SocialPostService $social,
    ) {}

    /**
     * @return array{countries: array<int, string>, languages: array<string, string>, platforms: array<string, string>, quota: array<string, mixed>, price: array{unavailable: string|null, has_saved: bool, url: string}, social: array{unavailable: string|null, image_unavailable: string|null, has_saved: bool, url: string}, open: string|null}|null
     */
    public function present(StoreProduct $product): ?array
    {
        $staff = auth('vendor')->user();

        if ($staff === null || ! $staff->can('update', $product) || ! tenancy()->initialized) {
            return null;
        }

        $tenant = tenant();
        $countries = $this->countries->query()->whereKey(array_map('intval', (array) ($tenant->selling_country_ids ?? [])))->get()
            ->mapWithKeys(static fn ($country): array => [$country->id => (string) $country->name])->all();
        $status = $this->quota->status(PlanLimit::AiCalls, (int) $tenant->getTenantKey());
        $prefix = $product->isOwn() ? 'catalog.own-products.' : 'catalog.products.';
        $open = request()->query('ai');

        return [
            'countries' => $countries,
            'languages' => $this->languages->storeLanguages(),
            'platforms' => SocialPlatform::options(),
            'quota' => $status->toClient(),
            'price' => [
                'unavailable' => AiActions::reason(...AiActions::priceFinder()) ?? ($countries === [] ? (string) __('ai::tools.price_finder.no_countries') : null),
                'has_saved' => $this->prices->allForProduct($product->id)->contains(static fn (StoreProductPriceData $row): bool => $row->hasResult()),
                'url' => vendor_route($prefix.'ai-price', ['product' => $product->id]),
            ],
            'social' => [
                'unavailable' => AiActions::reason(AiAction::SocialCaption),
                'image_unavailable' => AiActions::reason(AiAction::SocialImage),
                'has_saved' => $this->social->hasSaved($product),
                'url' => vendor_route($prefix.'ai-social', ['product' => $product->id]),
            ],
            'open' => in_array($open, ['price', 'social'], true) ? $open : null,
        ];
    }
}
