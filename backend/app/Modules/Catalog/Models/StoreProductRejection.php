<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A new central product the store declined (tenant DB, decision #181): the central
 * `products.id`, who rejected it and when. Deleting the row restores the product to the
 * pending review list.
 *
 * @property int $id
 * @property int $central_product_id
 * @property int|null $rejected_by
 * @property Carbon $rejected_at
 */
class StoreProductRejection extends Model
{
    public $timestamps = false;

    protected $table = 'store_product_rejections';

    /**
     * @var list<string>
     */
    protected $fillable = ['central_product_id', 'rejected_by', 'rejected_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'central_product_id' => 'integer',
            'rejected_by' => 'integer',
            'rejected_at' => 'datetime',
        ];
    }
}
