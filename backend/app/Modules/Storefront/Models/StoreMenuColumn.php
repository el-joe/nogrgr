<?php

namespace App\Modules\Storefront\Models;

use App\Modules\Ai\Contracts\AiTranslatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Translatable\HasTranslations;

/**
 * Footer link column of the store (tenant DB, Store design › Menus): a translated title
 * and its links (StoreMenuLink, placement footer) in sort order. `key` = the theme-default
 * column it was seeded from (company / service / help / customer_service / policies /
 * company_info), null for columns the store added.
 *
 * @property int $id
 * @property string|null $key
 * @property string $title
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StoreMenuColumn extends Model implements AiTranslatable
{
    use HasTranslations;

    protected $table = 'store_menu_columns';

    /**
     * @var list<string>
     */
    public array $translatable = ['title'];

    /**
     * @var list<string>
     */
    protected $fillable = ['key', 'title', 'sort_order'];

    /**
     * @return list<string>
     */
    public function aiTranslatableFields(): array
    {
        return $this->translatable;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @return HasMany<StoreMenuLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(StoreMenuLink::class, 'column_id')->orderBy('sort_order')->orderBy('id');
    }
}
