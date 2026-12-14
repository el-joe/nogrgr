<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront;

use App\Modules\Storefront\DTOs\Catalog\ListingQuery;
use App\Modules\Storefront\Enums\ListingKind;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\RendersListings;
use App\Modules\Storefront\Services\Catalog\CategoryCatalog;
use App\Modules\Storefront\Services\Catalog\OffersPageService;
use App\Modules\Storefront\Services\Catalog\ProductListing;
use App\Modules\Storefront\Services\Seo\StorefrontSeo;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Best selling / New in / Top rated / Offers (Figma 1:1191, variant notes 137:113051) and the
 * Trending now / Featured / Recommended badge sections' pages (decision #227, same template).
 */
class ListingController extends Controller
{
    use RendersListings;

    public function __construct(
        private readonly ProductListing $listing,
        private readonly CategoryCatalog $categories,
        private readonly StorefrontSeo $seo,
    ) {}

    public function bestSelling(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::BestSelling);
    }

    public function newIn(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::NewIn);
    }

    public function topRated(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::TopRated);
    }

    public function trending(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::Trending);
    }

    public function featured(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::Featured);
    }

    public function recommended(Request $request): View|JsonResponse
    {
        return $this->show($request, ListingKind::Recommended);
    }

    public function offers(Request $request, OffersPageService $offers): View|JsonResponse
    {
        /* Souqify draws the bare /offers as a hub of sale rails (Figma 283:23155); "view all" opens the filtered listing. */
        $theme = app(StorefrontContext::class)->theme();

        if ($theme->family === ThemeFamily::Souqify && $theme->customVersionId === null && ! $request->ajax() && ! $request->hasAny(ListingQuery::PARAMS)) {
            $title = __st('catalog.listing.offers.title');
            $crumbs = [['name' => __st('shell.home'), 'url' => route('storefront.home')], ['name' => $title, 'url' => route('storefront.offers')]];
            $page = $offers->page();

            return StorefrontView::make('pages.offers', [
                'title' => $title,
                'crumbs' => $crumbs,
                'offers' => $page,
                'seo' => $this->seo->listing($title, __st('catalog.listing.offers.description'), $page->cards(), $crumbs, [], true),
            ]);
        }

        return $this->show($request, ListingKind::Offers);
    }

    private function show(Request $request, ListingKind $kind): View|JsonResponse
    {
        $query = ListingQuery::fromRequest($request, $kind);
        $result = $this->listing->listing($query);
        $title = __st('catalog.listing.'.$kind->textKey().'.title');
        $title = $query->saleKey !== null ? (app(OffersPageService::class)->saleTitle($query->saleKey) ?? $title) : $title;
        $crumbs = [['name' => __st('shell.home'), 'url' => route('storefront.home')], ['name' => $title, 'url' => route($kind->routeName())]];

        return $this->listingResponse($request, 'pages.listing', $query, $result, [
            'kind' => $kind,
            'title' => $title,
            'crumbs' => $crumbs,
            'category' => null,
            'categoryOptions' => array_map(static fn (array $node): array => ['id' => $node['category']->id, 'name' => (string) $node['category']->name], $this->categories->tree()),
            'cardTag' => match ($kind) {
                ListingKind::BestSelling => 'best',
                ListingKind::NewIn => 'new',
                ListingKind::TopRated => 'rating',
                ListingKind::Offers => 'discount',
                default => null,
            },
            'seo' => $this->seo->listing($title, __st('catalog.listing.'.$kind->textKey().'.description'), $result->cards, $crumbs, ['page' => $query->page], $query->activeFilters() === 0),
        ]);
    }
}
