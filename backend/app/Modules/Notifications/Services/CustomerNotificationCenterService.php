<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Identity\Models\Customer;
use App\Modules\Notifications\DTOs\CustomerInboxItemData;
use App\Modules\Notifications\DTOs\CustomerInboxQueryData;
use App\Modules\Notifications\Enums\CustomerInboxKind;
use App\Modules\Notifications\Models\PanelNotificationRecord;
use App\Modules\Notifications\Repositories\Contracts\TenantNotificationRepositoryContract;
use App\Modules\Notifications\Support\CustomerUnreadCounter;
use App\Modules\Notifications\Support\InboxText;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\Route;

/**
 * Customer notification centre of the storefront (storefront shell spec, section 5): the
 * database rows every customer notification writes (orders, shipping, returns, back in
 * stock, support tickets, reviews) in the store DB, newest first, a page at a time; open one
 * (marks it read, returns its target), mark all read, unread count. Only the signed-in
 * customer's own rows are ever read: every query goes through `queryFor($customer)`.
 */
class CustomerNotificationCenterService
{
    public function __construct(
        private readonly TenantNotificationRepositoryContract $notifications,
        private readonly CustomerUnreadCounter $counter,
    ) {}

    /**
     * Simple pagination (no total count query): the page loads more while there are more.
     *
     * @return Paginator<int, CustomerInboxItemData>
     */
    public function page(Customer $customer, CustomerInboxQueryData $query): Paginator
    {
        $page = $this->notifications->queryFor($customer)
            ->latest()
            ->latest('id')
            ->simplePaginate(CustomerInboxQueryData::PER_PAGE, ['*'], 'page', max(1, $query->page));

        $now = now();
        $page->setCollection($page->getCollection()->map(fn (PanelNotificationRecord $record): CustomerInboxItemData => $this->item($record, $now)));

        return $page;
    }

    public function unreadCount(Customer $customer): int
    {
        return $this->counter->count($customer);
    }

    /**
     * Marks the row read and answers its same-site target; null when it is not the customer's.
     */
    public function open(Customer $customer, string $id): ?string
    {
        $record = $this->notifications->findFor($customer, $id);

        if ($record === null) {
            return null;
        }

        if ($record->read_at === null) {
            $record->markAsRead();
            $this->counter->forget($customer);
        }

        return $this->target(is_array($record->data) ? $record->data : []);
    }

    public function markAllRead(Customer $customer): int
    {
        $updated = $this->notifications->markAllRead($customer);
        $this->counter->forget($customer);

        return $updated;
    }

    private function item(PanelNotificationRecord $record, CarbonInterface $now): CustomerInboxItemData
    {
        $data = is_array($record->data) ? $record->data : [];
        $created = $record->created_at ?? $now;
        $day = match (true) {
            $created->isSameDay($now) => 'today',
            $created->isSameDay($now->copy()->subDay()) => 'yesterday',
            default => 'earlier',
        };

        return new CustomerInboxItemData(
            id: (string) $record->id,
            kind: CustomerInboxKind::fromEvent((string) ($data['event'] ?? '')),
            title: InboxText::render($data, 'title'),
            body: InboxText::render($data, 'body'),
            day: $day,
            time: $this->timeLabel($created, $now, $day),
            datetime: $created->toIso8601String(),
            unread: $record->read_at === null,
            openUrl: route('storefront.account.inbox.open', ['notification' => $record->id]),
        );
    }

    /**
     * Today: "12 min ago" / "2 h ago"; yesterday: "Yesterday, 18:40"; earlier: "28 Nov".
     */
    private function timeLabel(CarbonInterface $created, CarbonInterface $now, string $day): string
    {
        $minutes = (int) max(0, $created->diffInMinutes($now));

        return match ($day) {
            'today' => match (true) {
                $minutes < 1 => __st('inbox.just_now'),
                $minutes < 60 => __st('inbox.minutes_ago', ['count' => (string) $minutes]),
                default => __st('inbox.hours_ago', ['count' => (string) intdiv($minutes, 60)]),
            },
            'yesterday' => __st('inbox.yesterday_at', ['time' => $created->format('H:i')]),
            default => $created->copy()->locale(app()->getLocale())->translatedFormat($created->isSameYear($now) ? 'j M' : 'j M Y'),
        };
    }

    /**
     * Where a row leads: the order, the support ticket, or the product / page link the
     * notification carries (path + query only, so it always stays on this store).
     *
     * @param  array<string, mixed>  $data
     */
    private function target(array $data): string
    {
        $orderUuid = $data['order_uuid'] ?? null;

        if (is_string($orderUuid) && $orderUuid !== '' && Route::has('storefront.orders.show')) {
            return route('storefront.orders.show', ['order' => $orderUuid]);
        }

        $ticketId = $data['ticket_id'] ?? null;

        if (is_int($ticketId) && Route::has('storefront.support.show')) {
            return route('storefront.support.show', ['ticket' => $ticketId]);
        }

        $url = $data['url'] ?? null;
        $path = is_string($url) && $url !== '' ? parse_url($url, PHP_URL_PATH) : null;

        if (is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//')) {
            $query = parse_url((string) $url, PHP_URL_QUERY);

            return url($path.(is_string($query) && $query !== '' ? '?'.$query : ''));
        }

        return route('storefront.account.inbox');
    }
}
