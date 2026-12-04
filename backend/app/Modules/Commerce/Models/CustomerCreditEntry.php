<?php

namespace App\Modules\Commerce\Models;

use App\Modules\Commerce\Enums\CreditEntryType;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of a customer's store-credit ledger (tenant DB, USD minor units, append-only).
 *
 * @property int $id
 * @property int $customer_id
 * @property CreditEntryType $type
 * @property Money $amount_minor signed
 * @property Money $balance_after_minor
 * @property string|null $reference
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class CustomerCreditEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'customer_credit_entries';

    /**
     * @var list<string>
     */
    protected $fillable = ['customer_id', 'type', 'amount_minor', 'balance_after_minor', 'reference', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'type' => CreditEntryType::class,
            'amount_minor' => MoneyCast::class.':USD',
            'balance_after_minor' => MoneyCast::class.':USD',
        ];
    }
}
