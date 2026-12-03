<?php

namespace App\Shared\Tenancy;

use App\Shared\Http\ErrorPages;
use App\Shared\Http\JsonResponder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A store host that cannot show a store (decision #201): unknown / reserved sub-domain,
 * unconnected custom domain, closed or still-preparing store. Rendered as the central
 * website "store host" page (HTML) or a JSON error (APIs / AJAX), never a blind redirect.
 */
final class StoreHostException extends HttpException
{
    public function __construct(public readonly StoreHostProblem $problem, public readonly string $host)
    {
        $retry = $problem->retryAfter();

        parent::__construct($problem->status(), (string) __('content::site.errors.store.'.$problem->value.'_title'), null, $retry !== null ? ['Retry-After' => (string) $retry] : []);
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*', 'store-api/*')) {
            return JsonResponder::error($this->getMessage(), $this->getStatusCode())->withHeaders($this->getHeaders());
        }

        return ErrorPages::storeHost($this, $request);
    }
}
