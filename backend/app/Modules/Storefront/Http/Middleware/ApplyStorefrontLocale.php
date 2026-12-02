<?php

namespace App\Modules\Storefront\Http\Middleware;

use App\Modules\Localization\Services\StoreLanguages;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Shared\Http\Middleware\SetLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront language (decision #179), after the shared SetLocale:
 *   1. `?lang=` in one of the STORE's languages: used and remembered (the `locale` cookie) -
 *      the shopper's own pick, and what hreflang / canonical URLs point to;
 *   2. the remembered pick, while the store still has that language on;
 *   3. no pick yet: the main language of the visitor's country when the store has it on,
 *      else the store's default language. Nothing is stored, so it follows the country.
 * Never redirects. `?country=XX` (detection override) is applied first.
 */
class ApplyStorefrontLocale
{
    public function __construct(
        private readonly StoreLanguages $languages,
        private readonly StorefrontContext $context,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->context->applyCountryOverride($request);

        $requested = $request->query('lang');
        $cookie = $request->cookie(SetLocale::COOKIE);

        if (is_string($requested) && $this->languages->supports($requested)) {
            app()->setLocale($requested);
            Cookie::queue(Cookie::make(SetLocale::COOKIE, $requested, 60 * 24 * 365, httpOnly: false));
        } elseif ($this->languages->supports($cookie)) {
            app()->setLocale((string) $cookie);
        } else {
            app()->setLocale($this->languages->forCountry($this->context->languageCountry()));
        }

        return $next($request);
    }
}
