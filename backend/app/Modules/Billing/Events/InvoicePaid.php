<?php

namespace App\Modules\Billing\Events;

use App\Modules\Billing\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A platform invoice was paid (in full). $collectedMinor is what this last payment brought in:
 * the total, or the remaining balance after part payments (null = the total).
 */
final class InvoicePaid
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public readonly Invoice $invoice, public readonly ?int $collectedMinor = null) {}
}
