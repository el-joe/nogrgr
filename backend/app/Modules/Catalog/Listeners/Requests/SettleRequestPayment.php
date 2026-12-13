<?php

namespace App\Modules\Catalog\Listeners\Requests;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\InvoicePartiallyPaid;
use App\Modules\Catalog\Services\Requests\RequestPaymentService;

/**
 * A paid Billing invoice settles the request payment it was issued for; a part payment
 * (deposit) marks it partially paid.
 */
final class SettleRequestPayment
{
    public function __construct(private readonly RequestPaymentService $payments) {}

    public function handle(InvoicePaid|InvoicePartiallyPaid $event): void
    {
        if ($event->invoice->billable_type !== 'request_payment') {
            return;
        }

        $event instanceof InvoicePaid
            ? $this->payments->markPaidByInvoice($event->invoice)
            : $this->payments->markPartiallyPaidByInvoice($event->invoice);
    }
}
