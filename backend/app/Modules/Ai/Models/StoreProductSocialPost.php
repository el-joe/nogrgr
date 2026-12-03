<?php

namespace App\Modules\Ai\Models;

use App\Modules\Ai\Enums\AiRunStatus;
use App\Modules\Ai\Enums\SocialPlatform;
use App\Modules\Catalog\Models\StoreProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saved AI social post of one store product for one platform and language (tenant DB,
 * decision #187): the generated caption + hashtags, `text` = what the vendor copies (and
 * may edit), and an optional AI image on the store's public disk (`ai-social/<product>/`).
 *
 * @property int $id
 * @property int $store_product_id
 * @property int|null $run_id
 * @property string|null $tone
 * @property SocialPlatform $platform
 * @property string $locale
 * @property AiRunStatus $status
 * @property string|null $caption
 * @property list<string>|null $hashtags
 * @property string|null $text
 * @property bool $with_image
 * @property string|null $image_path
 * @property string|null $image_error
 * @property string|null $error
 * @property int|null $requested_by
 * @property Carbon|null $requested_at
 * @property Carbon|null $generated_at
 * @property Carbon $updated_at
 */
class StoreProductSocialPost extends Model
{
    public const DIRECTORY = 'ai-social';

    protected $table = 'store_product_social_posts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_product_id', 'run_id', 'platform', 'locale', 'status', 'tone', 'caption', 'hashtags', 'text', 'with_image', 'image_path',
        'image_error', 'error', 'requested_by', 'requested_at', 'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'store_product_id' => 'integer',
            'run_id' => 'integer',
            'platform' => SocialPlatform::class,
            'status' => AiRunStatus::class,
            'hashtags' => 'array',
            'with_image' => 'boolean',
            'requested_by' => 'integer',
            'requested_at' => 'datetime',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StoreProduct, $this>
     */
    public function storeProduct(): BelongsTo
    {
        return $this->belongsTo(StoreProduct::class);
    }

    public function hasResult(): bool
    {
        return $this->generated_at !== null && (string) $this->text !== '';
    }
}
