<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Storefront\Services\CustomThemes\CustomThemeService;
use App\Modules\Storefront\Services\CustomThemes\CustomTwigThemeRenderer;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Shared\Tenancy\CentralDomains;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Throwable;

/**
 * Themed error pages on store hosts (SF-ECO-036, SF-ALL-001..004): resources/views/errors/*
 * ask for the store view of a status code; central hosts and unknown hosts keep their
 * own pages. Error views may render outside the route middleware (unmatched URL), so the
 * store is identified here by its domain / sub-domain when tenancy is not running yet.
 */
final class StoreErrorPage
{
    /**
     * @var array<int, string>
     */
    private const VIEWS = [
        403 => 'pages.errors.403',
        404 => 'pages.errors.404',
        419 => 'pages.errors.419',
        500 => 'pages.errors.500',
        502 => 'pages.errors.500',
        503 => 'pages.errors.maintenance',
    ];

    /**
     * Every other 4xx (400, 401, 405, 410, 413, 429 …): the store page with the store header,
     * footer and bottom menu (decision #201).
     */
    private const CLIENT_ERROR_VIEW = 'pages.errors.status';

    /**
     * The resolved theme view for a status code on a store host, else null.
     */
    public static function view(string $code, ?Request $request = null): ?string
    {
        $request ??= request();

        $view = self::VIEWS[(int) $code] ?? ((int) $code >= 400 && (int) $code < 500 ? self::CLIENT_ERROR_VIEW : null);

        if ($view === null || in_array($request->getHost(), CentralDomains::all(), true) || ! self::storefrontRequest($request) || ! self::storeIdentified($request)) {
            return null;
        }

        try {
            $theme = app(StorefrontContext::class)->theme();

            // Custom Twig theme 404 / 500 (decision #121): a Blade bridge renders the theme's
            // template and falls back to the built-in view on any error.
            if ($theme->customVersionId !== null && in_array((int) $code, [404, 500], true)) {
                return 'storefront::custom-themes.error-'.(int) $code;
            }

            return StorefrontView::resolve($view);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * HTML of a custom theme error page, else the built-in error view (used by the
     * storefront::custom-themes.error-{code} bridge views).
     */
    public static function customHtml(int $code): string
    {
        $fallback = StorefrontView::resolve(self::VIEWS[$code]);
        $renderer = app(CustomTwigThemeRenderer::class);
        $version = $renderer->version((int) app(StorefrontContext::class)->theme()->customVersionId);

        if ($version !== null) {
            try {
                return $renderer->renderError($version, $code);
            } catch (Throwable $error) {
                app(CustomThemeService::class)->reportRenderFailure($version, $error);
            }
        }

        return view($fallback)->render();
    }

    /**
     * Storefront routes and unmatched URLs; the vendor panel / Store API on the same host keep theirs.
     */
    private static function storefrontRequest(Request $request): bool
    {
        $route = $request->route();
        $name = $route instanceof Route ? $route->getName() : null;

        return $name === null || $name === 'storefront-fallback' || str_starts_with($name, 'storefront.');
    }

    private static function storeIdentified(Request $request): bool
    {
        if (tenancy()->initialized) {
            return true;
        }

        try {
            app(InitializeTenancyByDomainOrSubdomain::class)->handle($request, static fn (): null => null);
        } catch (Throwable) {
            return false;
        }

        return tenancy()->initialized;
    }
}
