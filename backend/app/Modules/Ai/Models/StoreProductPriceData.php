<?php

namespace App\Modules\Ai\Models;

use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Enums\PriceFinderStage;
use App\Modules\Catalog\Models\StoreProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saved "Fetch AI price data" result of one store product in one selling country (tenant
 * DB, decision #187). Money columns are USD minor units. While a re-fetch is queued or
 * running the previous statistics and sources stay in place.
 *
 * @property int $id
 * @property int $store_product_id
 * @property int $country_id
 * @property int|null $run_id
 * @property bool $use_image
 * @property AiRunStatus $status
 * @property PriceFinderStage|null $stage
 * @property array{title: string, brand: string|null, model: string|null, gtin: string|null, query: string, vision: bool}|null $identity
 * @property int|null $min_minor
 * @property int|null $median_minor
 * @property int|null $max_minor
 * @property int|null $suggested_minor
 * @property int|null $own_price_minor
 * @property string|null $suggestion_basis
 * @property list<array{source: string, url: string, title: string, price_minor: int, original_price: float, currency: string, condition: string, in_stock: bool|null, confidence: float}>|null $sources
 * @property int $sample_size
 * @property array<string, int>|null $rejected
 * @property string|null $error
 * @property int|null $requested_by
 * @property Carbon|null $requested_at
 * @property Carbon|null $fetched_at
 * @property Carbon $created_at
 */
class StoreProductPriceData extends Model
{
    protected $table = 'store_product_price_data';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_product_id', 'run_id', 'country_id', 'status', 'stage', 'use_image', 'identity', 'min_minor', 'median_minor', 'max_minor',
        'suggested_minor', 'own_price_minor', 'suggestion_basis', 'sources', 'sample_size', 'rejected', 'error',
        'requested_by', 'requested_at', 'fetched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store_product_id' => 'integer',
            'country_id' => 'integer',
            'run_id' => 'integer',
            'use_image' => 'boolean',
            'status' => AiRunStatus::class,
            'stage' => PriceFinderStage::class,
            'identity' => 'array',
            'min_minor' => 'integer',
            'median_minor' => 'integer',
            'max_minor' => 'integer',
            'suggested_minor' => 'integer',
            'own_price_minor' => 'integer',
            'sources' => 'array',
            'sample_size' => 'integer',
            'rejected' => 'array',
            'requested_by' => 'integer',
            'requested_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StoreProduct, $this>
     */
    public function storeProduct(): BelongsTo
    {
        return $this->belongsTo(StoreProduct::class);
    }

    /**
     * A result was fetched at least once (shown even while a re-fetch runs or after one failed).
     */
    public function hasResult(): bool
    {
        return $this->fetched_at !== null;
    }
}
