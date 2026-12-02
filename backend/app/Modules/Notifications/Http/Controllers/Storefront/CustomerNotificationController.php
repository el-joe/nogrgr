<?php

namespace App\Modules\Notifications\Http\Controllers\Storefront;

use App\Modules\Identity\Models\Customer;
use App\Modules\Notifications\DTOs\CustomerInboxQueryData;
use App\Modules\Notifications\Http\Requests\Storefront\CustomerInboxRequest;
use App\Modules\Notifications\Services\CustomerNotificationCenterService;
use App\Shared\Http\Concerns\RespondsWithJsonOrRedirect;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Storefront notification centre ({store}/account/inbox, shell spec section 5): the page,
 * the next page as HTML rows for the infinite list, open one row (marks it read and goes
 * to its target), mark all read. Another customer's row answers 404.
 */
class CustomerNotificationController extends Controller
{
    use RespondsWithJsonOrRedirect;

    public function __construct(private readonly CustomerNotificationCenterService $center) {}

    public function index(CustomerInboxRequest $request): View|JsonResponse
    {
        $customer = $this->customer($request);
        $page = $this->center->page($customer, CustomerInboxQueryData::fromRequest($request));
        $next = $page->hasMorePages() ? $page->nextPageUrl() : null;

        if ($request->expectsJson()) {
            return JsonResponder::success('', [
                'html' => view('notifications::storefront.inbox._groups', ['items' => $page->items()])->render(),
                'next' => $next,
                'unread_count' => $this->center->unreadCount($customer),
            ]);
        }

        return view('notifications::storefront.inbox.index', [
            'items' => $page->items(),
            'next' => $next,
            'unread' => $this->center->unreadCount($customer),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $target = $this->center->open($this->customer($request), $notification);
        abort_if($target === null, 404);

        return redirect()->to($target);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $this->center->markAllRead($this->customer($request));

        return $this->respond($request, __st('inbox.all_read'), ['unread_count' => 0], route('storefront.account.inbox'));
    }

    private function customer(Request $request): Customer
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 401);

        return $customer;
    }
}
