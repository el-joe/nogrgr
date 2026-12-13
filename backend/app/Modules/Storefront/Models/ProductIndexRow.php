<?php

namespace App\Modules\Storefront\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of the persistent storefront product index (tenant DB, decision #224): a store
 * product as sold in one country. Written by ProductIndexer, read as plain rows by
 * ProductIndex (no model hydration on the storefront).
 */
class ProductIndexRow extends Model
{
    protected $table = 'storefront_product_index';

    public $timestamps = false;

    protected $guarded = [];
}
