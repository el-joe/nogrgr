<?php

namespace App\Modules\Ai\Http\Controllers\Vendor;

use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Http\Requests\Vendor\PriceFinderRequest;
use App\Modules\Ai\Http\Requests\Vendor\SocialPostRequest;
use App\Modules\Ai\Http\Requests\Vendor\SocialPostUpdateRequest;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Services\SocialPosts\SocialPostService;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-product AI tools of the vendor panel (decision #187, metered by the plan's monthly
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
            'quota' => $this->quotaPayload(AiFeature::PriceFinder),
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

        return JsonResponder::success((string) __('ai::tools.price_finder.queued'), data: ['price' => $finder->present($storeProduct, $country), 'quota' => $this->quotaPayload(AiFeature::PriceFinder)], status: 202);
    }

    /**
     * Saved social posts of the product (also polled while a run is active).
     */
    public function socialIndex(Request $request, SocialPostService $posts, int $product): JsonResponse
    {
        return JsonResponder::success(data: ['social' => $posts->present($this->product($request, $product)), 'quota' => $this->quotaPayload()]);
    }

    /**
     * Queue the posts of the chosen platforms × languages: 202; 429 = monthly quota
     * reached, 503 = the captions / image provider is unavailable, 422 = no store language.
     */
    public function socialGenerate(SocialPostRequest $request, SocialPostService $posts, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);

        try {
            $posts->request($storeProduct, $request->payload(), $request->user('vendor')?->id, $this->tenantId());
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), $exception->getMessage() === (string) __('ai::tools.errors.language') ? 422 : 503);
        }

        return JsonResponder::success((string) __('ai::tools.social.queued'), data: ['social' => $posts->present($storeProduct), 'quota' => $this->quotaPayload()], status: 202);
    }

    public function socialUpdate(SocialPostUpdateRequest $request, SocialPostService $posts, int $product, int $post): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $posts->updateText($posts->find($storeProduct, $post), (string) $request->validated('text'));

        return JsonResponder::success((string) __('ai::tools.social.saved'));
    }

    public function socialDestroy(Request $request, SocialPostService $posts, int $product, int $post): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $posts->delete($posts->find($storeProduct, $post));

        return JsonResponder::success((string) __('ai::tools.social.deleted'), data: ['social' => $posts->present($storeProduct)]);
    }

    /**
     * The tool's own monthly run quota line (decision #218), else the shared AI calls quota.
     *
     * @return array<string, mixed>
     */
    private function quotaPayload(AiFeature $feature = AiFeature::SocialPost): array
    {
        return ($this->quota->toolStatus($feature, $this->tenantId()) ?? $this->quota->status(PlanLimit::AiCalls, $this->tenantId()))->toClient();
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
