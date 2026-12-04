<?php

namespace App\Modules\Engagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A product a customer opened (tenant DB, Account › Browsing history).
 *
 * @property int $id
 * @property int $customer_id
 * @property int $store_product_id
 * @property Carbon $viewed_at
 */
class BrowsingHistoryEntry extends Model
{
    public $timestamps = false;

    protected $table = 'customer_browsing_history';

    /**
     * @var list<string>
     */
    protected $fillable = ['customer_id', 'store_product_id', 'viewed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['customer_id' => 'integer', 'store_product_id' => 'integer', 'viewed_at' => 'datetime'];
    }
}
