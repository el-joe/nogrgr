<?php

namespace App\Shared\Http;

use App\Modules\Affiliates\Support\AffiliateErrorPage;
use App\Modules\Storefront\Support\StoreErrorPage;
use App\Shared\Http\Middleware\SetLocale;
use App\Shared\Support\Locale;
use App\Shared\Tenancy\CentralDomains;
use App\Shared\Tenancy\StoreHostException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * HTML error pages for every host (decision #204). One status is answered by the first
 * page that renders, in this order:
 *   affiliate panel → admin / owner / vendor panel page → central website page (central
 *   host) → the store theme page (store host with a resolved store) → the static central
 *   page (content::central.errors.code, no database / tenancy, texts from lang files).
 * A page that throws while rendering (database down, store not readable) falls through to
 * the next one, so the last page always renders. JSON requests never come here.
 */
final class ErrorPages
{
    /**
     * Statuses with their own texts; other 4xx use "generic", other 5xx use 500.
     *
     * @var list<string>
     */
    public const CODES = ['400', '401', '403', '404', '405', '410', '413', '419', '429', '500', '502', '503'];

    public static function response(Throwable $exception, Request $request): Response
    {
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        return new Response(self::html($exception, $status, $request), $status, $headers + ['X-Robots-Tag' => 'noindex']);
    }

    /**
     * The store host page (unknown store, reserved sub-domain, unconnected domain, closed or
     * preparing store), always in the central website design.
     */
    public static function storeHost(StoreHostException $exception, Request $request): Response
    {
        self::applyLocale($request, acceptLanguage: true);

        $html = self::first([
            ['content::central.errors.store-host', ['problem' => $exception->problem, 'host' => $exception->host]],
            ['content::central.errors.code', ['code' => (string) $exception->getStatusCode(), 'static' => true]],
        ], $exception);

        return new Response($html, $exception->getStatusCode(), $exception->getHeaders() + ['X-Robots-Tag' => 'noindex']);
    }

    public static function html(?Throwable $exception, int|string $status, ?Request $request = null): string
    {
        $request ??= request();
        $code = (string) $status;
        $central = in_array($request->getHost(), CentralDomains::all(), true);
        $message = self::message($exception, $code);
        $retryAfter = self::retryAfter($exception);
        $serverError = (int) $code >= 500;

        self::applyLocale($request, acceptLanguage: false);

        $candidates = [];

        if (AffiliateErrorPage::applies() && in_array($code, AffiliateErrorPage::CODES, true)) {
            $candidates[] = ['affiliates::errors.page', ['code' => $code, 'message' => $message]];
        }

        if (($surface = PanelErrorPage::surface($request)) !== null) {
            $candidates[] = [PanelErrorPage::VIEW, ['surface' => $surface, 'code' => $code, 'message' => $message]];
        }

        if ($central) {
            $own = 'content::central.errors.'.$code;
            $candidates[] = [View::exists($own) && in_array($code, ['404', '419', '500', '503'], true) ? $own : 'content::central.errors.code', ['code' => $code, 'retryAfter' => $retryAfter, 'static' => $serverError]];
        } elseif (! $serverError || $code === '503') {
            try {
                $store = StoreErrorPage::view($code, $request);
            } catch (Throwable) {
                $store = null;
            }

            if ($store !== null) {
                $candidates[] = [$store, ['code' => $code, 'retryAfter' => $retryAfter]];
            }
        } else {
            // 5xx on a store host: the store's own (light) 500 page when the store still reads, else the static page.
            try {
                $store = StoreErrorPage::view('500', $request);
            } catch (Throwable) {
                $store = null;
            }

            if ($store !== null) {
                $candidates[] = [$store, ['code' => $code]];
            }
        }

        if (! $central && $candidates === []) {
            self::applyLocale($request, acceptLanguage: true);
        }

        $candidates[] = ['content::central.errors.code', ['code' => $code, 'retryAfter' => $retryAfter, 'static' => true]];

        return self::first($candidates, $exception);
    }

    /**
     * Title / text key of a status: its own, "generic" for other 4xx, 500 for other 5xx.
     */
    public static function textKey(int|string $status): string
    {
        $code = (string) $status;

        return in_array($code, self::CODES, true) ? $code : ((int) $code >= 500 ? '500' : 'generic');
    }

    /**
     * Icon of a status on the pages without a Figma frame (icon disc + small code).
     */
    public static function icon(int|string $status): string
    {
        return match (self::textKey($status)) {
            '401', '403' => 'lock',
            '404' => 'search',
            '410' => 'cancel-circle',
            '413' => 'file',
            '419', '429' => 'clock',
            '500', '502' => 'server',
            '503' => 'settings',
            'generic' => 'info',
            default => 'alert-triangle',
        };
    }

    /**
     * Seconds until a retry helps (Retry-After of 429 / 503), else null.
     */
    public static function retrySeconds(?Throwable $exception): ?int
    {
        $value = $exception instanceof HttpExceptionInterface ? ($exception->getHeaders()['Retry-After'] ?? null) : null;

        return is_numeric($value) ? max(1, (int) $value) : null;
    }

    private static function retryAfter(?Throwable $exception): ?Carbon
    {
        $seconds = self::retrySeconds($exception);

        return $seconds !== null ? now()->addSeconds($seconds) : null;
    }

    /**
     * A message the app passed to abort() (translated key); framework / package defaults are dropped.
     */
    private static function message(?Throwable $exception, string $code): ?string
    {
        if ($code !== '403' || $exception === null || $exception instanceof UnauthorizedException || $exception->getPrevious() instanceof UnauthorizedException) {
            return null;
        }

        $raw = $exception->getMessage();

        return $raw === '' || in_array($raw, ['Forbidden', 'This action is unauthorized.', 'Unauthorized.'], true) ? null : (string) __($raw);
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $candidates
     */
    private static function first(array $candidates, ?Throwable $exception): string
    {
        $shared = ['exception' => $exception, 'errors' => new ViewErrorBag];
        $last = array_key_last($candidates);

        foreach ($candidates as $index => [$view, $data]) {
            try {
                return View::make($view, $data + $shared)->render();
            } catch (Throwable $failure) {
                if ($index === $last) {
                    throw $failure;
                }
            }
        }

        return '';
    }

    /**
     * Error pages may render outside the web middleware (unmatched host / route): ?lang=, the
     * locale cookie, then (pages without a store or central context) the browser language.
     */
    private static function applyLocale(Request $request, bool $acceptLanguage): void
    {
        foreach ([$request->query('lang'), $request->cookie(SetLocale::COOKIE)] as $requested) {
            if (is_string($requested) && Locale::isSupported($requested)) {
                app()->setLocale($requested);

                return;
            }
        }

        if (! $acceptLanguage) {
            return;
        }

        $preferred = $request->getPreferredLanguage(array_keys(Locale::enabled()));

        if (is_string($preferred) && Locale::isSupported($preferred)) {
            app()->setLocale($preferred);
        }
    }
}
