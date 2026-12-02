<?php

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Modules\Catalog\DTOs\BadgeAssignmentData;
use App\Modules\Catalog\DTOs\BadgeSettingsData;
use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Http\Concerns\AnswersDomainErrors;
use App\Modules\Catalog\Http\Requests\Admin\BadgeAssignRequest;
use App\Modules\Catalog\Http\Requests\Admin\BadgeCountryRequest;
use App\Modules\Catalog\Http\Requests\Admin\BadgeSettingsRequest;
use App\Modules\Catalog\Http\Requests\Admin\ProductSearchRequest;
use App\Modules\Catalog\Http\Requests\Admin\SortRequest;
use App\Modules\Catalog\Http\Resources\BadgeProductSearchResource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Modules\Catalog\Services\BadgeService;
use App\Modules\Catalog\Services\CategoryService;
use App\Modules\Catalog\Support\CatalogLocales;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * Admin › Catalog › Badges hub (ADM-017…017g, Figma 65:27887 / 65:29682): one tab per
 * badge, sortable product list, remove, assign modal (search or whole category) and
 * the badge settings card. `?country=<id>` switches every list action to that country's
 * own list; without it the "All countries" list is edited (decision #182).
 */
class BadgeController extends Controller
{
    use AnswersDomainErrors;

    public function __construct(
        private readonly BadgeService $badges,
        private readonly CategoryService $categories,
        private readonly CatalogLocales $locales,
    ) {}

    public function index(BadgeCountryRequest $country): View
    {
        return $this->page(BadgeType::cases()[0], $country->countryId());
    }

    public function show(BadgeCountryRequest $country, BadgeType $type): View
    {
        return $this->page($type, $country->countryId());
    }

    public function update(BadgeSettingsRequest $request, BadgeType $type): JsonResponse
    {
        $badge = $this->badges->updateSettings($this->badges->badge($type), BadgeSettingsData::fromArray($request->payload()));

        return JsonResponder::success(__('catalog::badges.settings_saved', ['name' => $badge->name]));
    }

    public function search(ProductSearchRequest $request, BadgeCountryRequest $country, BadgeType $type): JsonResponse
    {
        $results = $this->badges->searchProducts($this->badges->badge($type), $request->term(), $request->page(), $country->countryId());

        return response()->json([
            'data' => BadgeProductSearchResource::collection($results->getCollection())->resolve($request),
            'meta' => ['page' => $results->currentPage(), 'more' => $results->hasMorePages(), 'total' => $results->total()],
        ]);
    }

    public function assign(BadgeAssignRequest $request, BadgeCountryRequest $country, BadgeType $type): JsonResponse
    {
        try {
            $added = $this->badges->assign($this->badges->badge($type), BadgeAssignmentData::fromArray($request->payload()), $country->countryId());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(
            trans_choice('catalog::badges.assigned', $added, ['count' => $added]),
            ['added' => $added],
            $this->hubUrl($type, $country->countryId()),
        );
    }

    /**
     * Start a country's own list from the all-countries list.
     */
    public function copy(BadgeCountryRequest $country, BadgeType $type): JsonResponse
    {
        try {
            $added = $this->badges->copyDefaultList($this->badges->badge($type), $country->countryId());
        } catch (DomainException $exception) {
            return JsonResponder::error($exception->getMessage(), 422);
        }

        return JsonResponder::success(trans_choice('catalog::badges.assigned', $added, ['count' => $added]), ['added' => $added], $this->hubUrl($type, $country->countryId()));
    }

    public function remove(BadgeCountryRequest $country, BadgeType $type, Product $product): JsonResponse
    {
        return $this->attempt(
            fn () => $this->badges->remove($this->badges->badge($type), $product->id, $country->countryId()),
            __('catalog::badges.removed', ['name' => $product->name]),
            $this->hubUrl($type, $country->countryId()),
        );
    }

    public function sort(SortRequest $request, BadgeCountryRequest $country, BadgeType $type): JsonResponse
    {
        return $this->attempt(
            fn () => $this->badges->saveOrder($this->badges->badge($type), $request->ids(), $country->countryId()),
            __('catalog::badges.order_saved'),
        );
    }

    private function hubUrl(BadgeType $type, int $countryId): string
    {
        return route('admin.catalog.badges.show', [$type, ...$this->countryQuery($countryId)]);
    }

    /**
     * @return array{country?: int}
     */
    private function countryQuery(int $countryId): array
    {
        return $countryId === ProductBadgeAssignment::ALL_COUNTRIES ? [] : ['country' => $countryId];
    }

    private function page(BadgeType $type, int $countryId): View
    {
        $tabs = $this->badges->tabs($countryId);
        $badge = $tabs[$type->value]['badge'];
        $countries = $this->badges->countryOptions();

        return view('catalog::admin.badges.index', [
            'type' => $type,
            'badge' => $badge,
            'tabs' => $tabs,
            'assignments' => $this->badges->assignments($badge, $countryId),
            'countryId' => $countryId,
            'countryQuery' => $this->countryQuery($countryId),
            'countries' => $countries,
            'countryName' => $countryId === ProductBadgeAssignment::ALL_COUNTRIES ? null : ($countries[$countryId] ?? null),
            'ownListCountries' => $this->badges->countriesWithOwnList($badge),
            'defaultCount' => $countryId === ProductBadgeAssignment::ALL_COUNTRIES ? 0 : $this->badges->assignments($badge)->count(),
            'categories' => $this->categories->optionsWithCounts(),
            'locales' => $this->locales->all(),
        ]);
    }
}
