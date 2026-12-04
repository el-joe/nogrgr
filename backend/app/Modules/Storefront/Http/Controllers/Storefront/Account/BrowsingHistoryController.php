<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront\Account;

use App\Modules\Engagement\Services\BrowsingHistoryService;
use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\ServesCustomerPages;
use App\Modules\Storefront\Services\Account\AccountMenuPages;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Account › Browsing history: products the customer opened (newest first), remove one, clear all.
 */
class BrowsingHistoryController extends Controller
{
    use ServesCustomerPages;

    public function index(AccountMenuPages $pages): View
    {
        return StorefrontView::make('pages.account.history', $pages->history($this->customer()) + [
            'seo' => $this->privateSeo(__st('menu.history.title')),
        ]);
    }

    public function destroy(int $product, BrowsingHistoryService $history): RedirectResponse
    {
        $history->remove($this->customer(), $product);

        return back()->with('status', __st('menu.history.removed'));
    }

    public function clear(BrowsingHistoryService $history): RedirectResponse
    {
        $history->clear($this->customer());

        return back()->with('status', __st('menu.history.cleared'));
    }
}
