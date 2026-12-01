{{-- Customer column of VEN-025 (Figma 12:15544): name (links to the detail); e-mail as tooltip; avatar initials on the phone card (12:23838). --}}
<a href="{{ vendor_route('sales.customers.show', ['customer' => $customer->id]) }}" class="vnd-customer-link inline-flex min-w-0 items-center gap-2" @if ($customer->email) title="{{ $customer->email }}" @endif>
    <x-ui::avatar :name="(string) $customer->name" :size="40" class="vnd-customer-avatar shrink-0" />
    <span class="grid min-w-0">
        <span class="truncate hover:text-ink-brand">{{ $customer->name }}</span>
        @if ($customer->email)
            <span class="vnd-customer-email truncate text-xs text-ink-secondary" dir="ltr">{{ $customer->email }}</span>
        @endif
    </span>
</a>
