<?php

namespace App\Modules\Catalog\Models\Requests;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalog\Enums\PaymentPortion;
use App\Modules\Catalog\Enums\PaymentRequestStatus;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyCast;
use App\Shared\Tenancy\Concerns\BelongsToCurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Payment request on a manufacturing / brand request. Each one is billed through a Billing
 * invoice (billable = this row); the vendor pays the invoice, InvoicePaid marks it paid.
 *
 * @property int $id
 * @property string $requestable_type
 * @property int $requestable_id
 * @property int $tenant_id
 * @property string $label
 * @property Money $amount
 * @property int|null $deposit_percent
 * @property string $currency
 * @property PaymentRequestStatus $status
 * @property int|null $invoice_id
 * @property string|null $note
 * @property int|null $created_by
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $created_at
 * @property-read Invoice|null $invoice
 */
class RequestPayment extends Model
{
    use BelongsToCurrentTenant;
    use CentralConnection;

    protected $table = 'catalog_request_payments';

    protected $guarded = ['id'];

    /**
     * @return MorphTo<Model, $this>
     */
    public function requestable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The deposit share of the amount (USD minor units, rounded half up); null without a usable
     * deposit. Deposit + remaining always equals the amount: the remaining is amount − deposit.
     */
    public function depositAmount(): ?Money
    {
        if ($this->deposit_percent === null) {
            return null;
        }

        $deposit = $this->amount->percentage($this->deposit_percent);

        return $deposit->isPositive() && $deposit->lessThan($this->amount) ? $deposit : null;
    }

    public function paidAmount(): Money
    {
        return match ($this->status) {
            PaymentRequestStatus::Paid => $this->amount,
            PaymentRequestStatus::PartiallyPaid => $this->invoice?->amountPaid() ?? Money::zero(),
            default => Money::zero(),
        };
    }

    public function remainingAmount(): Money
    {
        return $this->amount->subtract($this->paidAmount())->max(Money::zero());
    }

    public function isPayable(): bool
    {
        return in_array($this->status, [PaymentRequestStatus::Pending, PaymentRequestStatus::PartiallyPaid], true);
    }

    /**
     * What the store is charged now: the remaining balance after a deposit, else the deposit
     * (when chosen and set) or the full amount.
     */
    public function amountDue(PaymentPortion $portion): Money
    {
        if ($this->status === PaymentRequestStatus::PartiallyPaid) {
            return $this->remainingAmount();
        }

        return $portion === PaymentPortion::Deposit ? ($this->depositAmount() ?? $this->amount) : $this->amount;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'deposit_percent' => 'integer',
            'status' => PaymentRequestStatus::class,
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
