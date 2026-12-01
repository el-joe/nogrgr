{{--
    One inbox row (Figma 12:17282 row 1108 × 107–113 / mobile 311 × 150): title Medium 16 +
    "new" pill, body 16 #888580, meta line ("product id: 969", else the category), time and,
    while unread, the outline "Mark as read"; unread rows sit on #F5F5F5 r12. The row links
    to the notification target (open = mark read). Data from
    VendorNotificationInboxService::item().
--}}
@php
    /** @var \App\Modules\Notifications\Models\PanelNotificationRecord $notification */
    $item = app(\App\Modules\Notifications\Services\VendorNotificationInboxService::class)->item($notification);
@endphp
<article class="vnd-inbox-row" @if ($item['unread']) data-unread @endif data-notification-id="{{ $item['id'] }}" data-category="{{ $item['category'] }}">
    <a href="{{ $item['open_url'] }}" class="group grid min-w-0 flex-1 gap-2">
        <span class="flex items-center justify-between gap-3 lg:justify-start lg:gap-6">
            <span class="text-base font-medium text-ink group-hover:text-primary">{{ $item['title'] }}</span>
            @if ($item['unread'])
                <span class="vnd-inbox-new shrink-0">{{ __('notifications::panel.inbox.new') }}</span>
            @endif
        </span>
        @if ($item['body'] !== '')
            <span class="text-sm text-[#888580] sm:text-base">{{ $item['body'] }}</span>
        @endif
        <span class="text-xs text-[#888580] sm:text-sm">{{ $item['meta'] }}</span>
    </a>
    <div class="flex shrink-0 items-center justify-between gap-6">
        @if ($item['created_at'])
            <time datetime="{{ $item['created_at'] }}" class="text-xs text-[#888580] sm:text-sm">{{ $item['time'] }}</time>
        @endif
        @if ($item['unread'])
            <button type="button" class="vnd-inbox-mark max-lg:max-w-[200px]" data-notification-mark data-url="{{ $item['mark_url'] }}" data-read="1">{{ __('notifications::panel.inbox.mark_read') }}</button>
        @endif
    </div>
</article>
