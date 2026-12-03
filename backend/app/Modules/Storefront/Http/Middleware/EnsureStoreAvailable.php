<?php

namespace App\Modules\Storefront\Http\Middleware;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Tenancy\StoreHostException;
use App\Shared\Tenancy\StoreHostProblem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public storefront gate (SF-ALL-001 / 003, old StoreLaunchGate + suspension; statuses by
 * decision #204): registered and active but not launched from the setup wizard (decision
 * #160; signed-in staff still preview it) shows the themed "Opening soon" page (503 +
 * Retry-After, with the newsletter "Notify me" form); suspended (admin or unpaid plan) the
 * themed "temporarily unavailable" page (403); cancelled = closed (410) and pending /
 * provisioning / failed = "being prepared" (503) show the central store host page. Only `storefront.*` routes are gated; the vendor panel, Store API
 * and the newsletter sign-up stay reachable. Pushed onto the `web` group by the
 * Storefront module, so it runs after tenancy was initialised by `tenant.web`.
 */
class EnsureStoreAvailable
{
    /**
     * @var list<string>
     */
    private const ALWAYS_OPEN = ['storefront.newsletter.store', 'storefront.robots', 'storefront.preferences'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenancy()->initialized ? tenant() : null;

        if (! $tenant instanceof Tenant || ! $request->routeIs('storefront.*', 'storefront-fallback') || $request->routeIs(...self::ALWAYS_OPEN)) {
            return $next($request);
        }

        return match ($tenant->status) {
            TenantStatus::Suspended => $this->page('pages.errors.suspended', Response::HTTP_FORBIDDEN),
            TenantStatus::Cancelled => throw new StoreHostException(StoreHostProblem::Closed, strtolower($request->getHost())),
            TenantStatus::Pending, TenantStatus::Provisioning, TenantStatus::Failed => throw new StoreHostException(StoreHostProblem::Preparing, strtolower($request->getHost())),
            default => $tenant->isLaunchPending() && ! auth('vendor')->check()
                ? $this->page('pages.errors.not-launched', Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '3600'])
                : $next($request),
        };
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function page(string $view, int $status, array $headers = []): Response
    {
        return response()->view(StorefrontView::resolve($view), [], $status, $headers + ['X-Robots-Tag' => 'noindex']);
    }
}
