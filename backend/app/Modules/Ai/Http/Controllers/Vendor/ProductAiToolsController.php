<?php

namespace App\Modules\Ai\Http\Controllers\Vendor;

use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Exceptions\AiRequestException;
use App\Modules\Ai\Http\Requests\Vendor\PriceFinderRequest;
use App\Modules\Ai\Http\Requests\Vendor\SocialPostRequest;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-product AI tools of the vendor panel (decision #185, metered by the plan's monthly
 * `ai_calls`): VEN-010b "Fetch AI price data" (queued, saved per product + country, a
 * suggestion only) and VEN-010c AI social posts. Imported products under catalog.products
 * (catalog.products.manage), own products under catalog.own-products
 * (catalog.own-products.manage); the product policy `update` is checked as well.
 * 429 = monthly quota reached ("limit reached" state), 503 = provider problem.
 */
class ProductAiToolsController extends Controller
{
    public function __construct(private readonly AiQuotaService $quota) {}

    /**
     * Saved price data of the product in one selling country (also polled while a fetch runs).
     */
    public function priceShow(PriceFinderRequest $request, PriceFinderService $finder, CountryRepositoryContract $countries, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);

        return JsonResponder::success(data: [
            'price' => $finder->present($storeProduct, $countries->findOrFail((int) $request->validated('country_id'))),
            'quota' => $this->quotaPayload(),
        ]);
    }

    /**
     * Queue a (re-)fetch: 202 with the queued state; 429 = monthly quota reached, 503 = the
     * price finder's provider is unavailable (the button is disabled in that case).
     */
    public function priceFetch(PriceFinderRequest $request, PriceFinderService $finder, CountryRepositoryContract $countries, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $country = $countries->findOrFail((int) $request->validated('country_id'));

        try {
            $finder->request($storeProduct, $country, $request->user('vendor')?->id, $this->tenantId());
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }

        return JsonResponder::success((string) __('ai::tools.price_finder.queued'), data: ['price' => $finder->present($storeProduct, $country), 'quota' => $this->quotaPayload()], status: 202);
    }

    public function socialPost(SocialPostRequest $request, SocialPostService $posts, ProductAiTranslationService $languages, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $locale = (string) $request->validated('locale');
        $available = $languages->storeLanguages();

        if (! array_key_exists($locale, $available)) {
            return JsonResponder::error((string) __('ai::tools.errors.language'), 422);
        }

        $tenant = tenant();
        $link = StoreSettingsService::storeUrl($tenant).'/products/'.$storeProduct->id;

        return $this->guard(fn (): JsonResponse => JsonResponder::success(data: [
            'post' => $posts->generate($storeProduct, $request->platform(), $locale, $available[$locale], $link, (string) ($tenant->name ?? ''), null),
            'quota' => $this->quotaPayload(),
        ]));
    }

    /**
     * @param  callable(): JsonResponse  $call
     */
    private function guard(callable $call): JsonResponse
    {
        try {
            return $call();
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (AiRequestException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function quotaPayload(): array
    {
        return $this->quota->status(PlanLimit::AiCalls, $this->tenantId())->toClient();
    }

    private function tenantId(): int
    {
        return (int) tenant()?->getTenantKey();
    }

    private function product(Request $request, int $id): StoreProduct
    {
        $own = str_contains((string) $request->route()?->getName(), '.own-products.');
        $product = $own ? app(OwnProductService::class)->find($id) : app(StoreCatalogService::class)->find($id);
        $this->authorizeForUser($request->user('vendor'), 'update', $product);

        return $product;
    }
}
