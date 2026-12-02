<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Services\CustomerProfileService;
use App\Modules\Localization\Services\StoreLanguages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Storefront language for signed-in customers: `?lang=` (already applied by
 * ApplyStorefrontLocale) is saved on the account; otherwise the account's saved language is
 * applied while the store still has it on. Guests keep the language of ApplyStorefrontLocale.
 */
class ApplyCustomerLocale
{
    public function __construct(
        private readonly CustomerProfileService $profiles,
        private readonly StoreLanguages $languages,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof Customer) {
            $requested = $request->query('lang');

            if ($this->languages->supports($requested)) {
                $this->profiles->rememberLocale($customer, $requested);
            } elseif ($this->languages->supports($customer->locale)) {
                app()->setLocale((string) $customer->locale);
            }
        }

        return $next($request);
    }
}
