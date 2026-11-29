<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront;

use App\Modules\Storefront\Enums\ListingSort;
use App\Modules\Storefront\Enums\ThemeFamily;
use App\Modules\Storefront\Services\Catalog\HomeService;
use App\Modules\Storefront\Services\Layouts\HomeSectionHydrator;
use App\Modules\Storefront\Services\Seo\StorefrontSeo;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Services\Themes\HomeLayoutService;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Store home (Ecommet 1:1002 / m 1:2656) and its "explore your interests" tab fragment.
 */
class HomeController extends Controller
{
    public function __construct(
        private readonly HomeService $home,
        private readonly StorefrontSeo $seo,
    ) {}

    public function __invoke(): View
    {
        $theme = app(StorefrontContext::class)->theme();
        $extra = in_array($theme->family, [ThemeFamily::Elora, ThemeFamily::Souqify], true) ? $this->home->elora() + ['variant' => $theme->variant] : [];
        /* Essence (v1), Bloom (v2), Noir (v3), Coral (v4), Breeze (v5) and Velvet (v6) draw category tiles with a product photo fallback. */
        if ($theme->family === ThemeFamily::Elora && $theme->variant <= 6) {
            $extra += $this->home->eloraBase();
        }
        /* Bloom (v2), Noir (v3), Coral (v4), Breeze (v5) and Velvet (v6): "Recommended For You" is a grid whose next pages load on scroll (home.tab). */
        if ($theme->family === ThemeFamily::Elora && in_array($theme->variant, [2, 3, 4, 5, 6], true)) {
            $page = $this->home->tab('recommended', 1, HomeService::RECOMMENDED_PAGE);
            $extra += [
                'recommendedPage' => $page?->cards ?? [],
                /* Noir (v3), Coral (v4), Breeze (v5) and Velvet (v6) draw no corner badges (not in Figma): the paged fragments keep that (`badges=0`). */
                'recommendedNext' => $page?->hasMore() ? route('storefront.home.tab', ['tab' => 'recommended', 'page' => 2] + (in_array($theme->variant, [3, 4, 5, 6], true) ? ['badges' => 0] : [])) : null,
            ];
        }
        /* Ecommet keeps the old Ecommet home's counts: 10 cards per grid page / "See More",
           5 lightning deals per live flash sale, newest products under "Explore your interests". */
        $sections = $theme->family === ThemeFamily::Ecommet
            ? $this->home->sections(HomeService::ECOMMET_PAGE, HomeService::ECOMMET_DEALS_PER_SALE, ListingSort::Newest)
            : $this->home->sections();

        return StorefrontView::make('pages.home', $sections + $extra + [
            'seo' => $this->seo->home(),
            // Home sections: the store's published page-builder layout (VEN-032) or the theme's admin
            // order (ADM-087, decision #120), disabled / hidden-in-country ones removed, settings applied.
            'homeSections' => app(HomeSectionHydrator::class)->hydrate($theme->family, app(HomeLayoutService::class)->sections($theme)),
        ]);
    }

    /**
     * Cards of one home tab page: JSON {html, next_url, total}.
     */
    public function tab(Request $request, string $tab): JsonResponse
    {
        $page = max(1, min(100, $request->integer('page', 1)));
        $family = app(StorefrontContext::class)->theme()->family;
        $ecommet = $family === ThemeFamily::Ecommet;
        $elora = $family === ThemeFamily::Elora;
        $result = $ecommet
            ? $this->home->tab($tab, $page, HomeService::ECOMMET_PAGE, ListingSort::Newest)
            : $this->home->tab($tab, $page, $elora ? HomeService::RECOMMENDED_PAGE : HomeService::GRID);
        abort_if($result === null, 404);

        return new JsonResponse([
            'html' => $elora
                ? view('storefront::themes.elora.partials.listing-cards', ['cards' => $result->cards, 'deliveryBy' => $this->home->deliveryBy(), 'badges' => $request->query('badges') !== '0'])->render()
                : view(StorefrontView::resolve('partials.card-grid-items'), ['cards' => $result->cards, 'variant' => 'grid', 'tag' => null, 'ribbon' => false, 'offset' => ($page - 1) * $result->perPage])->render(),
            'next_url' => $result->hasMore() ? route('storefront.home.tab', ['tab' => $tab, 'page' => $page + 1] + ($request->query('badges') === '0' ? ['badges' => 0] : [])) : null,
            'total' => $result->total,
            'page' => $page,
        ]);
    }
}
