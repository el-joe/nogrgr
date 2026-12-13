<?php

namespace App\Modules\Billing\Events;

use App\Modules\Billing\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A part payment (e.g. a request payment deposit) was captured on an invoice; it stays payable.
 */
final class InvoicePartiallyPaid
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public readonly Invoice $invoice, public readonly int $amountMinor, public readonly string $reference) {}
}
