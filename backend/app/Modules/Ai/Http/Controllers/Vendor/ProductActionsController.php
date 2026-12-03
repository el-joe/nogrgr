<?php

namespace App\Modules\Ai\Http\Controllers\Vendor;

use App\Modules\Ai\Enums\AiFeature;
use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Exceptions\AiQuotaExceededException;
use App\Modules\Ai\Http\Requests\Vendor\PriceApplyRequest;
use App\Modules\Ai\Http\Requests\Vendor\PriceBatchRequest;
use App\Modules\Ai\Http\Requests\Vendor\ShareLinksRequest;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\PriceFinder\PriceSuggestionApplier;
use App\Modules\Ai\Services\Product\ProductAiRunService;
use App\Modules\Ai\Services\Quota\AiQuotaService;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Ai\Support\ProductActionsPresenter;
use App\Modules\Ai\Support\ProductSharePresenter;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\OwnProductService;
use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Product actions of the vendor product card ⋯ menu and product page header (approved
 * design "Vendor product AI actions — additions" 335:10147, decision #218). The modal
 * bodies are remote fragments (panels/remote-modal.js) so the card grid and the edit page
 * share ONE implementation:
 *  - social / price / translate: the AI tool bodies (catalog.products.manage — the policy
 *    `update` is checked as well), wired to the existing tool endpoints;
 *  - share (VEN-010d): storefront canonical link + targets + QR (catalog.products.view);
 *  - History of the social / price runs (list / delete);
 *  - multi-country "Fetch prices" and "Apply to price list" (plan → confirm → save through
 *    the price list service, #206).
 * Imported products under catalog.products, own products under catalog.own-products.
 */
class ProductActionsController extends Controller
{
    public function __construct(private readonly ProductActionsPresenter $presenter) {}

    public function social(Request $request, int $product): View
    {
        $storeProduct = $this->product($request, $product);

        return view('ai::vendor.product-actions.social', ['product' => $storeProduct, 'header' => $this->presenter->header($storeProduct), 'tool' => $this->presenter->social($storeProduct)]);
    }

    public function price(Request $request, int $product): View
    {
        $storeProduct = $this->product($request, $product);

        return view('ai::vendor.product-actions.price', ['product' => $storeProduct, 'header' => $this->presenter->header($storeProduct), 'tool' => $this->presenter->price($storeProduct)]);
    }

    public function translate(Request $request, int $product): View
    {
        $storeProduct = $this->product($request, $product);

        return view('ai::vendor.product-actions.translate', ['product' => $storeProduct, 'header' => $this->presenter->header($storeProduct), 'tool' => $this->presenter->translate($storeProduct)]);
    }

    public function share(Request $request, ProductSharePresenter $share, int $product): View
    {
        $storeProduct = $this->product($request, $product, 'view');

        return view('ai::vendor.product-actions.share', ['product' => $storeProduct, 'share' => $share->present($storeProduct)]);
    }

    /**
     * Share link + targets for another language, tracking switch or edited message (one
     * builder: ShareLinks, decision #211 / #218).
     */
    public function shareLinks(ShareLinksRequest $request, ProductSharePresenter $share, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product, 'view');

        return JsonResponder::success(data: $share->links($storeProduct, (string) $request->validated('locale'), $request->boolean('tracking'), $request->validated('message')));
    }

    public function history(Request $request, ProductAiRunService $runs, int $product, string $kind): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $runKind = AiRunKind::tryFrom($kind) ?? abort(404);

        return JsonResponder::success(data: ['runs' => $runs->history($storeProduct, $runKind), 'days' => $runs->retentionDays($runKind)]);
    }

    public function historyDestroy(Request $request, ProductAiRunService $runs, int $product, string $kind, int $run): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $runKind = AiRunKind::tryFrom($kind) ?? abort(404);
        $runs->delete($runs->find($storeProduct, $runKind, $run));

        return JsonResponder::success((string) __('ai::actions.history.deleted'), data: ['runs' => $runs->history($storeProduct, $runKind)]);
    }

    /**
     * "Cancel job": stops the product's waiting / running posts or country fetches of this
     * kind (a provider call already under way still finishes and saves its result).
     */
    public function historyCancel(Request $request, ProductAiRunService $runs, int $product, string $kind): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $runKind = AiRunKind::tryFrom($kind) ?? abort(404);
        $count = $runs->cancel($storeProduct, $runKind);

        return JsonResponder::success((string) __($count > 0 ? 'ai::actions.cancelled' : 'ai::actions.nothing_to_cancel'), data: ['cancelled' => $count]);
    }

    /**
     * "Fetch prices" for the chosen countries: one History run, one queued job per country
     * (parallel). 429 = not enough runs left this month, 503 = provider unavailable.
     */
    public function priceBatch(PriceBatchRequest $request, PriceFinderService $finder, ProductAiRunService $runs, AiQuotaService $quota, CountryRepositoryContract $countries, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $tenantId = (int) tenant()?->getTenantKey();
        $staffId = $request->user('vendor')?->id;
        $selling = array_map('intval', (array) (tenant()?->selling_country_ids ?? []));
        $ids = array_values(array_intersect($request->countryIds(), $selling));
        $reason = AiActions::reason(...AiActions::priceFinder());

        if ($reason !== null) {
            return JsonResponder::error($reason, 503);
        }

        if ($ids === []) {
            return JsonResponder::error((string) __('ai::actions.price.pick_country'), 422);
        }

        try {
            $quota->ensureRuns(AiFeature::PriceFinder, $tenantId, count($ids));
            $run = $runs->start($storeProduct, AiRunKind::Price, ['country_ids' => $ids, 'include_image' => $request->boolean('include_image')], count($ids), $staffId);

            foreach ($countries->query()->whereKey($ids)->get() as $country) {
                $finder->request($storeProduct, $country, $staffId, $tenantId, $run->id, $request->boolean('include_image'), true);
            }

            $runs->syncPrice($run->id);
        } catch (AiQuotaExceededException $exception) {
            return JsonResponder::error($exception->getMessage(), 429, ['quota' => $exception->status->toClient()]);
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 503);
        }

        return JsonResponder::success((string) __('ai::actions.price.queued'), data: ['run_id' => $run->id, 'quota' => $quota->toolStatus(AiFeature::PriceFinder, $tenantId)?->toClient()], status: 202);
    }

    /**
     * Every selling country's price data + the market summary (polled while a run is active).
     */
    public function priceOverview(Request $request, PriceFinderService $finder, AiQuotaService $quota, CountryRepositoryContract $countries, int $product): JsonResponse
    {
        $storeProduct = $this->product($request, $product);
        $selling = $countries->query()->whereKey(array_map('intval', (array) (tenant()?->selling_country_ids ?? [])))->orderBy('id')->get();

        return JsonResponder::success(data: $finder->overview($storeProduct, $selling) + ['quota' => $quota->toolStatus(AiFeature::PriceFinder, (int) tenant()?->getTenantKey())?->toClient()]);
    }

    /**
     * The confirm step of "Apply to price list": old → new customer price and profit per country.
     */
    public function pricePlan(PriceApplyRequest $request, PriceSuggestionApplier $applier, int $product): JsonResponse
    {
        try {
            $plan = $applier->plan($this->product($request, $product), $request->countryIds());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(data: ['rows' => $plan['rows']]);
    }

    public function priceApply(PriceApplyRequest $request, PriceSuggestionApplier $applier, int $product): JsonResponse
    {
        try {
            $count = $applier->apply($this->product($request, $product), $request->countryIds());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success((string) trans_choice('ai::actions.price.applied', $count, ['count' => $count]), data: ['count' => $count]);
    }

    /**
     * @param  'update'|'view'  $ability
     */
    private function product(Request $request, int $id, string $ability = 'update'): StoreProduct
    {
        $own = str_contains((string) $request->route()?->getName(), '.own-products.');
        $product = $own ? app(OwnProductService::class)->find($id) : app(StoreCatalogService::class)->find($id);
        $this->authorizeForUser($request->user('vendor'), $ability, $product);

        return $product;
    }
}
