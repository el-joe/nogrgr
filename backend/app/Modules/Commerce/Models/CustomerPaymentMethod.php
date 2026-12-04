<?php

namespace App\Modules\Commerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A saved payment method of a customer (tenant DB): the gateway's token reference plus
 * display data only (brand, last 4, expiry). Card numbers are never stored.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $gateway_code
 * @property string $provider_reference
 * @property string $brand
 * @property string $last4
 * @property int $exp_month
 * @property int $exp_year
 * @property bool $is_default
 * @property Carbon|null $created_at
 */
class CustomerPaymentMethod extends Model
{
    protected $table = 'customer_payment_methods';

    /**
     * @var list<string>
     */
    protected $fillable = ['customer_id', 'gateway_code', 'provider_reference', 'brand', 'last4', 'exp_month', 'exp_year', 'is_default'];

    /**
     * @var list<string>
     */
    protected $hidden = ['provider_reference'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'provider_reference' => 'encrypted',
            'exp_month' => 'integer',
            'exp_year' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function isExpired(): bool
    {
        return Carbon::create($this->exp_year, $this->exp_month, 1)->endOfMonth()->isPast();
    }
}
