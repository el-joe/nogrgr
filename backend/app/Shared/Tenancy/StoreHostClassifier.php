<?php

namespace App\Shared\Tenancy;

use App\Modules\Platform\Enums\DomainRequestStatus;
use App\Modules\Platform\Models\DomainRequest;
use App\Shared\Tenancy\Scopes\CurrentTenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Answers a host the tenancy middleware could not match to a store (decision #204):
 * `www.{base}` goes to the central website (301, same path); every other host gets a
 * StoreHostException explaining what the address is — an unknown store sub-domain, a
 * platform-reserved sub-domain, or a custom domain that is not (yet) connected.
 */
final class StoreHostClassifier
{
    /**
     * The tenancy middleware onFail handler.
     */
    public static function fail(Request $request): RedirectResponse
    {
        $host = strtolower($request->getHost());
        $label = self::subdomainLabel($host);

        if ($label === 'www') {
            return self::redirectToCentral($request);
        }

        throw new StoreHostException(self::classify($host, $label), $host);
    }

    public static function classify(string $host, ?string $label = null): StoreHostProblem
    {
        $label ??= self::subdomainLabel($host);

        if ($label !== null) {
            /** @var list<string> $reserved */
            $reserved = (array) config('tenancy.reserved_subdomains', []);

            return in_array($label, $reserved, true) ? StoreHostProblem::Reserved : StoreHostProblem::NotFound;
        }

        return self::customDomainPending($host) ? StoreHostProblem::DomainPending : StoreHostProblem::DomainNotConnected;
    }

    /**
     * The first label of a host under a central domain ("shop" for shop.example.com), else null.
     */
    public static function subdomainLabel(string $host): ?string
    {
        foreach (CentralDomains::all() as $central) {
            if ($host !== $central && Str::endsWith($host, '.'.$central)) {
                return explode('.', $host)[0];
            }
        }

        return null;
    }

    private static function customDomainPending(string $host): bool
    {
        $bare = Str::startsWith($host, 'www.') ? substr($host, 4) : $host;

        try {
            return DomainRequest::query()
                ->withoutGlobalScope(CurrentTenantScope::class)
                ->whereIn('host', array_values(array_unique([$host, $bare])))
                ->where('status', DomainRequestStatus::Pending)
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    private static function redirectToCentral(Request $request): RedirectResponse
    {
        $port = $request->getPort();
        $origin = $request->getScheme().'://'.CentralDomains::primary().(in_array($port, [80, 443, null], true) ? '' : ':'.$port);

        return new RedirectResponse($origin.$request->getRequestUri(), 301);
    }
}
