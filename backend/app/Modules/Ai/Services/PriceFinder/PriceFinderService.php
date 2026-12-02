<?php

namespace App\Modules\Ai\Services\PriceFinder;

use App\Modules\Ai\DTOs\AiUsageContext;
use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiErrorType;
use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Enums\PriceFinderStage;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Jobs\FetchProductPriceData;
use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Notifications\ProductAiToolNotification;
use App\Modules\Ai\Repositories\Contracts\StoreProductPriceDataRepositoryContract;
use App\Modules\Ai\Repositories\Contracts\TrustedRetailerRepositoryContract;
use App\Modules\Ai\Services\Providers\AiActionRunner;
use App\Modules\Ai\Services\Providers\AiClientFactory;
use App\Modules\Ai\Services\Providers\AiSession;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Support\ProductImageReader;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\CurrencyRepositoryContract;
use App\Shared\Money\Money;
use App\Shared\Services\BaseService;
use DomainException;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * "Fetch AI price data" of a store product (decision #187) — the old project's action,
 * rebuilt as a pipeline that can be trusted:
 *
 *   1. identify   title, manufacturer, model / part number, GTIN from the product; one
 *                 vision pass on the main image only when that is too weak (ProductIdentifier)
 *   2. search     OpenAI Responses `web_search`, scoped to the selling country and the
 *                 admin's trusted retailers of that country, answered in a strict JSON schema
 *   3. validate   in PHP (PriceListingValidator): same product, confidence, new condition,
 *                 trusted + actually consulted source, platform currency rate → USD, IQR outliers
 *   4. report     min · median · max, cited sources with links, suggested price from the
 *                 vendor's markup rules (PriceSuggestion) — saved per store product + country
 *
 * Nothing is scraped by us and nothing is applied to prices: the result is a saved
 * suggestion with its age. A fetch is explicit, runs as a queued job (FetchProductPriceData)
 * and counts once against the plan's monthly AI calls when the provider was called.
 */
class PriceFinderService extends BaseService
{
    /** A queued / running row older than this is a lost job and may be fetched again. */
    public const STALE_MINUTES = 10;

    public const LISTING_SCHEMA = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['listings'],
        'properties' => [
            'listings' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['source', 'url', 'title', 'price', 'currency', 'condition', 'in_stock', 'is_same_product', 'match_confidence'],
                    'properties' => [
                        'source' => ['type' => 'string', 'description' => 'Retailer name'],
                        'url' => ['type' => 'string', 'description' => 'Product page URL exactly as found'],
                        'title' => ['type' => 'string', 'description' => 'Listing title as shown on the page'],
                        'price' => ['type' => 'number', 'description' => 'Current selling price shown on the page, in the page currency, not converted'],
                        'currency' => ['type' => 'string', 'description' => 'ISO 4217 code of the page currency'],
                        'condition' => ['type' => 'string', 'enum' => ['new', 'used', 'refurbished', 'unknown']],
                        'in_stock' => ['type' => ['boolean', 'null']],
                        'is_same_product' => ['type' => 'boolean', 'description' => 'Same brand, model and size / capacity / pack count'],
                        'match_confidence' => ['type' => 'number', 'description' => '0 to 1'],
                    ],
                ],
            ],
        ],
    ];

    public function __construct(
        private readonly StoreProductPriceDataRepositoryContract $prices,
        private readonly TrustedRetailerRepositoryContract $retailers,
        private readonly StoreProductRepositoryContract $products,
        private readonly CountryRepositoryContract $countries,
        private readonly CurrencyRepositoryContract $currencies,
        private readonly StoreCatalogReader $reader,
        private readonly StoreProductPricingService $pricing,
        private readonly AiActionRunner $runner,
        private readonly AiClientFactory $clients,
        private readonly AiQuotaService $quota,
        private readonly VendorStaffRepositoryContract $staff,
    ) {}

    /**
     * Queue a (re-)fetch. An already waiting / running fetch of the same product + country
     * is returned as it is.
     *
     * @throws AiQuotaExceededException|DomainException
     */
    public function request(StoreProduct $product, Country $country, ?int $staffId, int $tenantId): StoreProductPriceData
    {
        $unavailable = $this->clients->availability(AiAction::PriceFinder);

        if (! $unavailable->available) {
            throw new DomainException((string) $unavailable->reason);
        }

        $row = $this->prices->firstOrNew($product->id, $country->id);

        if ($row->exists && $this->isActive($row)) {
            return $row;
        }

        $this->quota->ensureAvailable(AiFeature::PriceFinder, $tenantId);

        $row->fill(['status' => AiRunStatus::Queued, 'stage' => null, 'error' => null, 'requested_by' => $staffId, 'requested_at' => now()])->save();
        FetchProductPriceData::dispatch($row->id);

        return $row;
    }

    /**
     * The queued job: runs the pipeline and saves the result (or the failure, keeping the
     * previous result readable).
     */
    public function run(int $rowId): void
    {
        $row = $this->prices->find($rowId);

        if (! $row instanceof StoreProductPriceData || $row->status !== AiRunStatus::Queued) {
            return;
        }

        $product = $this->products->query()->find($row->store_product_id);
        $country = $this->countries->find($row->country_id);

        if (! $product instanceof StoreProduct || ! $country instanceof Country) {
            $this->fail($row, (string) __('ai::tools.price_finder.errors.product_missing'));

            return;
        }

        $this->stage($row, PriceFinderStage::Identify);
        $tenantId = (int) tenant()?->getTenantKey();

        try {
            $view = $this->reader->view($this->reader->load($product));
            $identity = ProductIdentifier::fromProduct($view);
            $domains = $this->retailers->domainsFor($country->id);

            $found = $this->runner->run(
                AiAction::PriceFinder,
                new AiUsageContext(AiFeature::PriceFinder, $tenantId, 'store_product:'.$product->id),
                function (AiSession $session) use ($row, $product, $view, $country, $domains, &$identity): array {
                    $client = $session->client();
                    $image = ProductIdentifier::isWeak($identity) ? ProductImageReader::main($product) : null;

                    if ($image !== null) {
                        $identity = ProductIdentifier::withVision($client, $identity, $image);
                    }

                    $this->stage($row, PriceFinderStage::Search, ['identity' => $identity]);

                    return $client->responses(self::prompt($identity, $view->summary, $country, $domains), self::searchOptions($country, $domains));
                },
                timeout: 240,
            );

            $this->stage($row, PriceFinderStage::Validate);
            $this->save($row, $product, $country, $identity, self::listings($found['text']), $domains, array_column($found['citations'], 'url'));
            $this->notify($row, 'ready', $view->name, $product);
        } catch (AiQuotaExceededException $exception) {
            $this->fail($row, $exception->getMessage());
        } catch (AiRequestException $exception) {
            report($exception);
            $this->fail($row, match (true) {
                $exception->type === AiErrorType::NotConfigured => (string) __('ai::providers.unavailable.not_configured'),
                $exception->type->isFatal() => (string) __('ai::providers.unavailable.connection_failed'),
                default => (string) __('ai::tools.price_finder.errors.provider'),
            });
            $this->notify($row, 'failed', (string) ($row->identity['title'] ?? ''), $product);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($row, (string) __('ai::tools.errors.generic'));
            $this->notify($row, 'failed', (string) ($row->identity['title'] ?? ''), $product);
        }
    }

    /**
     * Validates the listings and stores statistics, sources and the suggestion.
     *
     * @param  array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}  $identity
     * @param  list<mixed>  $listings
     * @param  list<string>  $domains
     * @param  list<string>  $citedUrls
     */
    public function save(StoreProductPriceData $row, StoreProduct $product, Country $country, array $identity, array $listings, array $domains, array $citedUrls): StoreProductPriceData
    {
        $cited = array_values(array_unique(array_filter(array_map(static fn (string $url): ?string => PriceListingValidator::host($url), $citedUrls))));
        $result = PriceListingValidator::validate(
            $listings,
            $this->rates(),
            (float) config('ai.price_finder.min_confidence', 0.6),
            $domains,
            $cited,
            (int) config('ai.price_finder.max_sources', 12),
        );
        $stats = PriceMath::summary(array_column($result['kept'], 'price_minor'));
        [$rule, $floor] = $this->ownPrices($product, $country->id);
        $suggestion = PriceSuggestion::suggest($rule, $floor, $stats['min'], $stats['median'], $stats['max']);

        /** @var StoreProductPriceData $row */
        $row = $this->prices->update($row, [
            'status' => AiRunStatus::Ready,
            'stage' => null,
            'identity' => $identity,
            'min_minor' => $stats['min'],
            'median_minor' => $stats['median'],
            'max_minor' => $stats['max'],
            'suggested_minor' => $suggestion['suggested'],
            'suggestion_basis' => $suggestion['basis'],
            'own_price_minor' => $rule,
            'sources' => $result['kept'],
            'sample_size' => count($result['kept']),
            'rejected' => $result['rejected'],
            'error' => null,
            'fetched_at' => now(),
        ]);

        return $row;
    }

    /**
     * State of the product's price data in one country for the modal.
     *
     * @return array<string, mixed>
     */
    public function present(StoreProduct $product, Country $country): array
    {
        $row = $this->prices->forProduct($product->id, $country->id);
        $money = static fn (?int $minor): ?string => $minor === null ? null : Money::ofMinor($minor)->format();
        $status = $row === null ? null : ($this->isActive($row) ? $row->status : ($row->status->isActive() ? AiRunStatus::Failed : $row->status));
        [$rule] = $this->ownPrices($product, $country->id);

        return [
            'country_id' => $country->id,
            'status' => $status?->value,
            'active' => $status?->isActive() ?? false,
            'stage' => $status?->isActive() ? ($row->stage?->value ?? 'queued') : null,
            'stage_label' => $status?->isActive() ? (string) __('ai::tools.price_finder.stages.'.($row->stage?->value ?? 'queued')) : null,
            'progress' => $status?->isActive() ? ($row->stage?->progress() ?? 5) : null,
            'error' => $status === AiRunStatus::Failed ? ($row->error ?: (string) __('ai::tools.price_finder.errors.timeout')) : null,
            'has_result' => $row?->hasResult() ?? false,
            'result' => $row !== null && $row->hasResult() ? [
                'fetched_at' => $row->fetched_at?->toIso8601String(),
                'age' => $row->fetched_at?->diffForHumans(),
                'stale' => $row->fetched_at !== null && $row->fetched_at->lt(now()->subDays((int) config('ai.price_finder.fresh_days', 7))),
                'identity' => $row->identity,
                'sample_size' => $row->sample_size,
                'min' => $money($row->min_minor),
                'median' => $money($row->median_minor),
                'max' => $money($row->max_minor),
                'suggested' => $money($row->suggested_minor),
                'suggested_amount' => $row->suggested_minor !== null ? Money::ofMinor($row->suggested_minor)->toDecimal() : null,
                'basis' => $row->suggestion_basis,
                'basis_label' => $row->suggestion_basis !== null ? (string) __('ai::tools.price_finder.basis.'.$row->suggestion_basis) : null,
                'own_price' => $money($rule ?? $row->own_price_minor),
                'sources' => array_map(static fn (array $source): array => $source + [
                    'price' => Money::ofMinor((int) $source['price_minor'])->format(),
                    'original' => $source['currency'] === Money::BASE_CURRENCY ? null : number_format((float) $source['original_price'], 2).' '.$source['currency'],
                ], $row->sources ?? []),
                'rejected' => array_sum($row->rejected ?? []),
                'rejected_label' => ($row->rejected ?? []) === [] ? null : implode(' · ', array_map(
                    static fn (string $reason, int $count): string => (string) trans_choice('ai::tools.price_finder.rejected.'.$reason, $count, ['count' => $count]),
                    array_keys($row->rejected ?? []),
                    $row->rejected ?? [],
                )),
            ] : null,
        ];
    }

    /**
     * @param  array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}  $identity
     * @param  list<string>  $domains
     */
    public static function prompt(array $identity, ?string $summary, Country $country, array $domains): string
    {
        $countryName = (string) $country->getTranslation('name', 'en');
        $lines = [
            'You are a pricing analyst. Find current retail listings of exactly this product, sold new to shoppers in '.$countryName.' ('.$country->iso2.').',
            'Product: '.$identity['query'],
        ];

        foreach (['brand' => 'Brand / manufacturer', 'model' => 'Model / part number', 'gtin' => 'GTIN / EAN / UPC'] as $key => $label) {
            if ($identity[$key] !== null) {
                $lines[] = $label.': '.$identity[$key];
            }
        }

        if ($summary !== null && trim(strip_tags($summary)) !== '') {
            $lines[] = 'Store description: '.mb_substr(trim(strip_tags($summary)), 0, 240);
        }

        $lines[] = 'Rules:';
        $lines[] = '- Use web search and open the retailer product pages. Report only what a page shows now.';
        $lines[] = '- One listing per retailer: its product page, never a search or category page. At most '.(int) config('ai.price_finder.max_sources', 12).' listings.';
        $lines[] = '- "price" is the current selling price exactly as shown, in the page currency ("currency" = its ISO 4217 code). Do not convert currencies and do not add shipping.';
        $lines[] = '- "is_same_product" is true only for the same brand, model and size / capacity / pack count; a different variant, a bundle or an accessory is false.';
        $lines[] = '- "match_confidence" (0 to 1) is how sure you are that the listing is this exact product.';
        $lines[] = '- "condition": new, used, refurbished or unknown. "in_stock": true, false or null when the page does not say.';
        $lines[] = '- Never invent a listing, a price or a URL. Return an empty "listings" array when nothing reliable is found.';

        if ($domains !== []) {
            $lines[] = 'Search only these retailers: '.implode(', ', $domains).'.';
        }

        return implode("\n", $lines);
    }

    /**
     * Responses API options: `web_search` scoped to the country (and the trusted retailer
     * domains when the country has a list), strict JSON schema output, consulted sources included.
     *
     * @param  list<string>  $domains
     * @return array<string, mixed>
     */
    public static function searchOptions(Country $country, array $domains): array
    {
        $tool = ['type' => 'web_search', 'user_location' => ['type' => 'approximate', 'country' => $country->iso2]];

        if ($domains !== []) {
            $tool['filters'] = ['allowed_domains' => array_slice($domains, 0, 100)];
        }

        return [
            'tools' => [$tool],
            'tool_choice' => 'auto',
            'include' => ['web_search_call.action.sources'],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'price_listings', 'strict' => true, 'schema' => self::LISTING_SCHEMA]],
        ];
    }

    /**
     * Listings of the model's JSON answer.
     *
     * @return list<mixed>
     *
     * @throws AiRequestException when the answer is not the schema
     */
    public static function listings(string $text): array
    {
        $decoded = json_decode(trim($text), true);

        if (! is_array($decoded) || ! is_array($decoded['listings'] ?? null)) {
            throw new AiRequestException(AiErrorType::InvalidResponse, 'Answer does not match the listing schema.');
        }

        return array_values($decoded['listings']);
    }

    /**
     * Platform exchange rates: currency code => units per 1 USD.
     *
     * @return array<string, float>
     */
    private function rates(): array
    {
        $rates = [Money::BASE_CURRENCY => 1.0];

        foreach (tenancy()->central(fn () => $this->currencies->query()->get()) as $currency) {
            if ($currency->hasUsableRate()) {
                $rates[strtoupper((string) $currency->code)] = $currency->isBase() ? 1.0 : (float) $currency->rate;
            }
        }

        return $rates;
    }

    /**
     * [shopper price by the vendor's rules, zero-profit floor] in USD minor units (null = unknown).
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function ownPrices(StoreProduct $product, int $countryId): array
    {
        try {
            if ($product->isOwn()) {
                $price = $this->pricing->ownPrice($product)->minor;

                return [$price > 0 ? $price : null, null];
            }

            $unit = $this->pricing->unitFor($product, null, $countryId);

            return $unit === null ? [null, null] : [$unit->displayPrice()->minor, $unit->cost->add($unit->fixedShipping)->minor];
        } catch (Throwable) {
            return [null, null];
        }
    }

    private function isActive(StoreProductPriceData $row): bool
    {
        return $row->status->isActive() && $row->requested_at !== null && $row->requested_at->gt(now()->subMinutes(self::STALE_MINUTES));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function stage(StoreProductPriceData $row, PriceFinderStage $stage, array $attributes = []): void
    {
        $this->prices->update($row, ['status' => AiRunStatus::Running, 'stage' => $stage] + $attributes);
    }

    private function fail(StoreProductPriceData $row, string $message): void
    {
        $this->prices->update($row, ['status' => AiRunStatus::Failed, 'stage' => null, 'error' => mb_substr($message, 0, 500)]);
    }

    private function notify(StoreProductPriceData $row, string $event, string $productName, StoreProduct $product): void
    {
        try {
            $recipient = $row->requested_by !== null ? $this->staff->find($row->requested_by) : null;

            if ($recipient instanceof VendorStaff) {
                $route = $product->isOwn() ? 'catalog.own-products.edit' : 'catalog.products.edit';
                Notification::send([$recipient], new ProductAiToolNotification('price_'.$event, ['product' => $productName], vendor_route($route, ['product' => $product->id, 'ai' => 'price'])));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
