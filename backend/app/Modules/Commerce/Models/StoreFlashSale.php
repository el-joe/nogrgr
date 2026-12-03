<?php

namespace App\Modules\Commerce\Models;

use App\Modules\Ai\Contracts\AiTranslatable;
use App\Modules\Commerce\Database\Factories\StoreFlashSaleFactory;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Media\BannerSize;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Translatable\HasTranslations;

/**
 * Store-owned flash sale (tenant DB, VEN-041): vendor-funded (source = vendor). Products
 * are typed pairs (central product id | own store product id); countries are central ids.
 *
 * @property int $id
 * @property string $title
 * @property float $discount_percentage
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $is_active
 * @property string|null $banner_path
 * @property int|null $banner_width
 * @property int|null $banner_height
 * @property string|null $mobile_banner_path
 * @property int|null $mobile_banner_width
 * @property int|null $mobile_banner_height
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, StoreFlashSaleProduct> $productRows
 * @property-read Collection<int, StoreFlashSaleCountry> $countryRows
 */
class StoreFlashSale extends Model implements AiTranslatable
{
    /** @use HasFactory<StoreFlashSaleFactory> */
    use HasFactory;

    use HasTranslations;
    use SoftDeletes;

    protected $table = 'store_flash_sales';

    /**
     * @var list<string>
     */
    public array $translatable = ['title'];

    /**
     * @var list<string>
     */
    protected $fillable = ['title', 'discount_percentage', 'starts_at', 'ends_at', 'is_active', 'banner_path', 'banner_width', 'banner_height', 'mobile_banner_path', 'mobile_banner_width', 'mobile_banner_height'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_percentage' => 'float',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'banner_width' => 'integer',
            'banner_height' => 'integer',
            'mobile_banner_width' => 'integer',
            'mobile_banner_height' => 'integer',
        ];
    }

    protected static function newFactory(): StoreFlashSaleFactory
    {
        return StoreFlashSaleFactory::new();
    }

    public function aiTranslatableFields(): array
    {
        return $this->translatable;
    }

    /**
     * @return HasMany<StoreFlashSaleProduct, $this>
     */
    public function productRows(): HasMany
    {
        return $this->hasMany(StoreFlashSaleProduct::class);
    }

    /**
     * @return HasMany<StoreFlashSaleCountry, $this>
     */
    public function countryRows(): HasMany
    {
        return $this->hasMany(StoreFlashSaleCountry::class);
    }

    /**
     * Banner on the store's (tenant-suffixed) public disk.
     */
    public function bannerUrl(): ?string
    {
        if ($this->banner_path === null) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$this->banner_path
            : Storage::disk('public')->url($this->banner_path);
    }

    public function mobileBannerUrl(): ?string
    {
        if ($this->mobile_banner_path === null) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$this->mobile_banner_path
            : Storage::disk('public')->url($this->mobile_banner_path);
    }

    /**
     * Null when the desktop and phone banner have the standard flash sale shape (or there is
     * no banner); else the "Re-upload at …" note of the panel lists (decision #214).
     */
    public function bannerReuploadNote(): ?string
    {
        if ($this->banner_path === null) {
            return null;
        }

        $size = BannerSize::FlashSale;
        $desktop = $size->matches($this->banner_width, $this->banner_height, 'desktop');
        $phone = $this->mobile_banner_path !== null && $size->matches($this->mobile_banner_width, $this->mobile_banner_height, 'phone');

        if ($desktop && $phone) {
            return null;
        }

        $format = static fn (array $box): string => $box[0].' × '.$box[1];

        return __('ui.banner_image.reupload_both', ['desktop' => $format($size->desktop()), 'phone' => $format($size->phone())]);
    }
}
