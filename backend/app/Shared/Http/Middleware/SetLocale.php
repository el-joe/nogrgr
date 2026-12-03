<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Interface language for every web surface: `?lang=ar` switches (and is remembered
 * in the plain `locale` cookie for a year), otherwise the cookie decides, otherwise
 * config('app.locale'). The topbar / login language switches link to `?lang=`.
 * Panel routes also accept every generated panel language (decision #195); other
 * surfaces (central site) keep the base languages and ignore such a cookie.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $requested = $request->query('lang');
        $panel = Locale::isPanelRequest($request);

        if (is_string($requested) && $this->accepts($requested, $panel)) {
            app()->setLocale($requested);
            Cookie::queue(Cookie::make(self::COOKIE, $requested, 60 * 24 * 365, httpOnly: false));
        } elseif ($this->accepts($cookie = $request->cookie(self::COOKIE), $panel)) {
            app()->setLocale((string) $cookie);
        }

        return $next($request);
    }

    private function accepts(mixed $locale, bool $panel): bool
    {
        if (! is_string($locale)) {
            return false;
        }

        return Locale::isSupported($locale) || ($panel && Locale::isPanelLanguage($locale));
    }
}
