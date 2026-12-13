<?php

namespace App\Modules\Storefront\Models;

use App\Modules\Ai\Contracts\AiTranslatable;
use App\Modules\Storefront\Enums\FooterColumn;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * Store menu link (tenant DB, Store design › Menus): a header nav link (store bar above
 * the theme header), a link in a footer column (`column_id`) or in the footer bottom bar
 * (placement legal). It targets a store page, category, product, built-in page or a custom
 * URL (MenuLinkTarget + target_ref; `url` only for custom links). An empty label shows the
 * target's own name. `footer_column` = legacy column of links made before columns existed.
 *
 * @property int $id
 * @property MenuLinkPlacement $placement
 * @property int|null $column_id
 * @property FooterColumn|null $footer_column
 * @property MenuLinkTarget $target_type
 * @property string|null $target_ref
 * @property string|null $label
 * @property string|null $url
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StoreMenuLink extends Model implements AiTranslatable
{
    use HasTranslations;

    protected $table = 'store_menu_links';

    /**
     * @var list<string>
     */
    public array $translatable = ['label'];

    /**
     * Fields the paid store translation run translates (decision #44).
     *
     * @return list<string>
     */
    public function aiTranslatableFields(): array
    {
        return $this->translatable;
    }

    /**
     * @var list<string>
     */
    protected $fillable = ['placement', 'column_id', 'footer_column', 'target_type', 'target_ref', 'label', 'url', 'is_active', 'sort_order'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['target_type' => 'custom'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placement' => MenuLinkPlacement::class,
            'footer_column' => FooterColumn::class,
            'target_type' => MenuLinkTarget::class,
            'column_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StoreMenuColumn, $this>
     */
    public function column(): BelongsTo
    {
        return $this->belongsTo(StoreMenuColumn::class, 'column_id');
    }

    public function isExternal(): bool
    {
        return $this->target_type === MenuLinkTarget::Custom && preg_match('#^https?://#i', (string) $this->url) === 1;
    }
}
