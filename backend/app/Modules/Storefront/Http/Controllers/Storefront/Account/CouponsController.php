<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront\Account;

use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\ServesCustomerPages;
use App\Modules\Storefront\Services\Account\AccountMenuPages;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;

/**
 * Account › Coupons & offers: the store's and the platform's coupons the customer can use
 * now (copy the code, apply it to the cart) and the ones already used.
 */
class CouponsController extends Controller
{
    use ServesCustomerPages;

    public function __invoke(AccountMenuPages $pages): View
    {
        return StorefrontView::make('pages.account.coupons', $pages->coupons($this->customer()) + [
            'seo' => $this->privateSeo(__st('menu.coupons.title')),
        ]);
    }
}
