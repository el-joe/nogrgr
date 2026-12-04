<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront\Account;

use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\ServesCustomerPages;
use App\Modules\Storefront\Services\Account\AccountMenuPages;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Account › Credit balance: the store-credit balance (USD ledger, shown in the display
 * currency) and its transaction history.
 */
class CreditController extends Controller
{
    use ServesCustomerPages;

    public function __invoke(Request $request, AccountMenuPages $pages): View
    {
        return StorefrontView::make('pages.account.credit', $pages->credit($this->customer(), max(1, $request->integer('page', 1))) + [
            'seo' => $this->privateSeo(__st('menu.credit.title')),
        ]);
    }
}
