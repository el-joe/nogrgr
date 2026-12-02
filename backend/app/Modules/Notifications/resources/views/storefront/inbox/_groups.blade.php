{{--
    Notification rows grouped by day (Today / Yesterday / Earlier), one card per group. Used
    for the first page and for every page the list loads after it (the script merges a group
    that continues the last one). Input: $items (list<CustomerInboxItemData>).
--}}
@foreach (collect($items)->groupBy('day') as $day => $rows)
    <section class="sf-inbox-group" data-inbox-group="{{ $day }}" aria-labelledby="sf-inbox-day-{{ $day }}-{{ $rows->first()->id }}">
        <h2 class="sf-inbox-day" id="sf-inbox-day-{{ $day }}-{{ $rows->first()->id }}">{{ __st('inbox.'.$day) }}</h2>
        <ul class="sf-inbox-card" role="list">
            @foreach ($rows as $item)
                <li data-reveal="fade-up">
                    <a href="{{ $item->openUrl }}" @class(['sf-inbox-row mo-press', 'is-unread' => $item->unread]) data-inbox-row>
                        <span class="sf-inbox-icon sf-inbox-tone-{{ $item->kind->tone() }}" aria-hidden="true"><x-ui::icon :name="$item->kind->icon()" :size="20" /></span>
                        <span class="sf-inbox-text">
                            <span class="sf-inbox-row-title" dir="auto">{{ $item->title }}</span>
                            @if ($item->body !== '')<span class="sf-inbox-row-body" dir="auto">{{ $item->body }}</span>@endif
                            <time class="sf-inbox-time" datetime="{{ $item->datetime }}">{{ $item->time }}</time>
                        </span>
                        @if ($item->unread)<span class="sf-inbox-dot" data-inbox-dot><span class="sr-only">{{ __st('inbox.unread_label') }}</span></span>@endif
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
