<?php

namespace App\Modules\Storefront\Http\Controllers\Storefront\Account;

use App\Modules\Engagement\Exceptions\EngagementException;
use App\Modules\Engagement\Services\Reviews\ReviewService;
use App\Modules\Storefront\Http\Controllers\Storefront\Concerns\ServesCustomerPages;
use App\Modules\Storefront\Services\Account\AccountMenuPages;
use App\Modules\Storefront\Support\StorefrontView;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Account › Your reviews: the customer's own reviews with their moderation state, delivered
 * items still waiting for a review, and deleting an own review. Writing stays in the order page.
 */
class ReviewsController extends Controller
{
    use ServesCustomerPages;

    public function index(Request $request, AccountMenuPages $pages): View
    {
        return StorefrontView::make('pages.account.reviews', $pages->reviews($this->customer(), max(1, $request->integer('page', 1))) + [
            'seo' => $this->privateSeo(__st('menu.reviews.title')),
        ]);
    }

    public function destroy(int $review, ReviewService $reviews): RedirectResponse
    {
        try {
            $reviews->deleteOwn($this->customer(), $review);
        } catch (EngagementException) {
            abort(404);
        }

        return back()->with('status', __st('menu.reviews.deleted'));
    }
}
