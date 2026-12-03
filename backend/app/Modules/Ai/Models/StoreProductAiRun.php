<?php

namespace App\Modules\Ai\Models;

use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Enums\AiRunOutcome;
use App\Modules\Catalog\Models\StoreProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One run of a product AI action (tenant DB, decision #218): what was asked (`settings`),
 * its state and the snapshot of what it produced (`results`), shown in the modal History.
 *
 * @property int $id
 * @property int $store_product_id
 * @property AiRunKind $kind
 * @property AiRunOutcome $status
 * @property array<string, mixed>|null $settings
 * @property array<string, mixed>|null $results
 * @property int $items
 * @property int $failed_items
 * @property int|null $requested_by
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StoreProductAiRun extends Model
{
    protected $table = 'store_product_ai_runs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_product_id', 'kind', 'status', 'settings', 'results', 'items', 'failed_items', 'requested_by', 'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store_product_id' => 'integer',
            'kind' => AiRunKind::class,
            'status' => AiRunOutcome::class,
            'settings' => 'array',
            'results' => 'array',
            'items' => 'integer',
            'failed_items' => 'integer',
            'requested_by' => 'integer',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StoreProduct, $this>
     */
    public function storeProduct(): BelongsTo
    {
        return $this->belongsTo(StoreProduct::class);
    }
}
