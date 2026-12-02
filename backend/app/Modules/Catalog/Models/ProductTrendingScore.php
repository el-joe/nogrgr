<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Sales-velocity score of one store product (central, precomputed; decision #173).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $store_product_id
 * @property int $score
 * @property Carbon $computed_at
 */
class ProductTrendingScore extends Model
{
    use CentralConnection;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['tenant_id', 'store_product_id', 'score', 'computed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tenant_id' => 'integer', 'store_product_id' => 'integer', 'score' => 'integer', 'computed_at' => 'datetime'];
    }
}
