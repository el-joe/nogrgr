<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront\Account;

use App\Modules\Commerce\Services\Account\SavedPaymentMethodService;
use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\ServesCustomerPages;
use App\Modules\Storefront\Services\Account\AccountMenuPages;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Account › Payment methods: saved gateway tokens (brand, last 4, expiry; set default,
 * remove) and the methods the store accepts. Card numbers are never handled here.
 */
class PaymentMethodsController extends Controller
{
    use ServesCustomerPages;

    public function index(AccountMenuPages $pages): View
    {
        return StorefrontView::make('pages.account.payment-methods', $pages->paymentMethods($this->customer()) + [
            'seo' => $this->privateSeo(__st('menu.payments.title')),
        ]);
    }

    public function default(int $method, SavedPaymentMethodService $methods): RedirectResponse
    {
        $this->orNotFound(fn () => $methods->makeDefault($this->customer(), $method));

        return back()->with('status', __st('menu.payments.default_set'));
    }

    public function destroy(int $method, SavedPaymentMethodService $methods): RedirectResponse
    {
        $this->orNotFound(fn () => $methods->remove($this->customer(), $method));

        return back()->with('status', __st('menu.payments.removed'));
    }
}
