<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\OwnProductData;
use App\Modules\Catalog\DTOs\Vendor\OwnVariantData;
use App\Modules\Catalog\Enums\MediaConversionStatus;
use App\Modules\Catalog\Enums\MediaType;
use App\Modules\Catalog\Enums\OwnProductSection;
use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Events\Store\OwnProductSaved;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Jobs\GenerateVideoPoster;
use App\Modules\Catalog\Models\CatalogMedia;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductVariant;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Inventory\Events\StoreStockChanged;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Media\ImageVariant;
use App\Shared\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Vendor-own products (VEN-016 … 016c): created and priced entirely by the store
 * (ORDER_FORMULAS §1 "own products": cost 0, profit = sell price, no fixed shipping).
 * Gallery on the tenant-suffixed `public` disk (tenant `catalog_media`). Content changes
 * fire OwnProductSaved for the P10 AI translation.
 */
class OwnProductService extends BaseService
{
    public const DISK = 'public';

    public const IMAGE_DIRECTORY = 'products';

    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly ImageOptimizer $images,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    public function listing(array $filters = []): Builder
    {
        return $this->store->ownListing($filters);
    }

    /**
     * @return array<string, Collection<int, StoreProduct>>
     */
    public function sections(int $limit = 3): array
    {
        $sections = [];

        foreach (OwnProductSection::cases() as $section) {
            $sections[$section->value] = $this->store->ownSection($section, $limit);
        }

        return $sections;
    }

    public function count(): int
    {
        return $this->store->query()->own()->count();
    }

    public function find(int $id): StoreProduct
    {
        return $this->store->findOwn($id) ?? throw (new ModelNotFoundException)->setModel(StoreProduct::class, [$id]);
    }

    public function create(OwnProductData $data): StoreProduct
    {
        $product = $this->transaction(function () use ($data): StoreProduct {
            /** @var StoreProduct $product */
            $product = $this->store->create([
                'source' => StoreProductSource::Own,
                'sort_order' => $this->store->nextSortOrder(),
                ...$this->attributes($data, null),
            ]);

            $this->syncChildren($product, $data);

            return $product;
        });

        $this->dispatchAfterCommit(new OwnProductSaved(StoreCatalogService::tenantId(), $product->id, true, $product->aiTranslatableFields()));
        $this->dispatchAfterCommit(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Created, [$product->id]));

        return $product;
    }

    public function update(StoreProduct $product, OwnProductData $data): StoreProduct
    {
        $changed = [];
        $previous = (int) $product->stock;

        $this->transaction(function () use ($product, $data, &$changed): void {
            $product->fill($this->attributes($data, $product));

            foreach ($product->aiTranslatableFields() as $field) {
                if ($product->isDirty($field)) {
                    $changed[] = $field;
                }
            }

            $product->save();
            $this->syncChildren($product, $data);
        });

        $this->dispatchAfterCommit(new OwnProductSaved(StoreCatalogService::tenantId(), $product->id, false, $changed));
        $this->dispatchAfterCommit(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Updated, [$product->id]));
        $product->refresh();
        $this->stockChanged($product, $previous);

        return $product;
    }

    public function delete(StoreProduct $product): void
    {
        $paths = $product->gallery()->get()->flatMap(static fn (CatalogMedia $media): array => $media->paths())->all();
        $id = $product->id;

        $this->transaction(function () use ($product): void {
            $product->gallery()->delete();
            $product->delete();
        });

        Storage::disk(self::DISK)->delete($paths);
        event(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Removed, [$id]));
    }

    public function setActive(StoreProduct $product, bool $active): StoreProduct
    {
        $product->forceFill(['is_active' => $active])->save();
        event(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Updated, [$product->id]));

        return $product;
    }

    /**
     * Inventory page (VEN-016b): product stock, or per-variant stock (product stock = sum).
     *
     * @param  array<int, int>  $variantStock  variant id => stock
     */
    public function updateStock(StoreProduct $product, ?int $stock, array $variantStock = []): StoreProduct
    {
        $previous = (int) $product->stock;

        $this->transaction(function () use ($product, $stock, $variantStock): void {
            $variants = $product->variants()->get();

            if ($variants->isNotEmpty()) {
                foreach ($variants as $variant) {
                    if (array_key_exists($variant->id, $variantStock)) {
                        $variant->forceFill(['stock' => max(0, $variantStock[$variant->id])])->save();
                    }
                }

                $stock = (int) $product->variants()->sum('stock');
            }

            $product->forceFill(['stock' => max(0, (int) $stock)])->save();
        });

        event(new StoreProductsChanged(StoreCatalogService::tenantId(), StoreProductChange::Updated, [$product->id]));
        $product->refresh();
        $this->stockChanged($product, $previous);

        return $product;
    }

    /**
     * Stock alerts (decision #124): low / out of stock to the team, back in stock to subscribers.
     */
    private function stockChanged(StoreProduct $product, int $previous): void
    {
        if ((int) $product->stock !== $previous) {
            $this->dispatchAfterCommit(new StoreStockChanged(StoreCatalogService::tenantId(), $product->id, $previous, (int) $product->stock));
        }
    }

    public static function imageUrl(CatalogMedia $media): string
    {
        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$media->path
            : $media->url();
    }

    /**
     * Sized copy of an own-product image (`card` for product cards / rails, `thumb` for
     * panel lists). Only AVIF mains written by the ImageOptimizer have copies; any
     * other file answers its own URL.
     */
    public static function sizedImageUrl(CatalogMedia $media, string $size): string
    {
        return (string) ImageVariant::url(self::imageUrl($media), $size);
    }

    public static function posterUrl(CatalogMedia $media): ?string
    {
        if ($media->poster_path === null) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$media->poster_path
            : $media->posterUrl();
    }

    public static function primaryImageUrl(StoreProduct $product, ?string $size = null): ?string
    {
        $media = $product->media->first();

        if (! $media instanceof CatalogMedia) {
            return null;
        }

        return $size !== null ? self::sizedImageUrl($media, $size) : self::imageUrl($media);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(OwnProductData $data, ?StoreProduct $existing): array
    {
        $hasVariants = $data->variants !== [];

        return [
            'name' => self::clean($data->name),
            'label' => self::clean($data->label),
            'summary' => self::clean($data->summary),
            'description' => self::clean($data->description),
            'sku' => $data->sku !== null && trim($data->sku) !== '' ? trim($data->sku) : null,
            'slug' => $this->uniqueSlug($data->slug ?: (string) (self::clean($data->name)['en'] ?? (array_values(self::clean($data->name))[0] ?? 'product')), $existing?->id),
            'weight_grams' => max(0, $data->weightGrams),
            'category_ids' => array_values(array_unique(array_map('intval', $data->categoryIds))),
            'store_category_ids' => array_values(array_unique(array_map('intval', $data->storeCategoryIds))),
            'country_ids' => $data->countryIds === null ? null : array_values(array_unique(array_map('intval', $data->countryIds))),
            'price' => $data->price,
            'sale_price' => $data->salePrice,
            'cost_price' => $data->costPrice,
            'stock' => $hasVariants ? array_sum(array_map(static fn ($variant): int => $variant->stock, $data->variants)) : max(0, $data->stock),
            'is_active' => $data->isActive,
            'is_featured' => $data->isFeatured,
            'manage_stock' => $data->manageStock,
            'is_taxable' => $data->isTaxable,
        ];
    }

    private function syncChildren(StoreProduct $product, OwnProductData $data): void
    {
        $keep = [];

        foreach (array_values($data->variants) as $position => $row) {
            /** @var StoreProductVariant|null $variant */
            $variant = $row->id !== null ? $product->variants()->whereKey($row->id)->first() : null;
            $attributes = [
                'title' => self::clean($row->title),
                'sku' => $row->sku,
                'price' => $row->price,
                'sale_price' => $row->salePrice,
                'stock' => max(0, $row->stock),
                'is_active' => $row->isActive,
                'position' => $position,
            ];

            $variant = $variant !== null ? tap($variant)->update($attributes) : $product->variants()->create($attributes);
            $this->syncVariantImage($variant, $row);
            $keep[] = $variant->id;
        }

        foreach ($product->variants()->whereNotIn('id', $keep)->get() as $gone) {
            $this->images->delete(self::DISK, $gone->image_path, ImagePlacement::ProductVariant);
            $gone->delete();
        }

        $this->syncImages($product, $data->keepImageIds, $data->images);
    }

    private function syncVariantImage(StoreProductVariant $variant, OwnVariantData $row): void
    {
        if ($row->image === null && ! $row->removeImage) {
            return;
        }

        $this->images->delete(self::DISK, $variant->image_path, ImagePlacement::ProductVariant);
        $path = null;

        if ($row->image !== null) {
            $path = $this->images->store($row->image, self::IMAGE_DIRECTORY.'/'.$variant->store_product_id.'/variants', self::DISK, ImagePlacement::ProductVariant, Str::uuid()->toString())->path;
        }

        $variant->forceFill(['image_path' => $path])->save();
    }

    public static function variantImageUrl(StoreProductVariant $variant): ?string
    {
        if ($variant->image_path === null) {
            return null;
        }

        $tenant = tenant();

        return $tenant instanceof Tenant
            ? StoreSettingsService::assetOrigin($tenant).'/tenancy/assets/'.$variant->image_path
            : Storage::disk(self::DISK)->url($variant->image_path);
    }

    /**
     * @param  list<int>  $keepIds  in display order (first = primary)
     * @param  list<UploadedFile>  $uploads
     */
    private function syncImages(StoreProduct $product, array $keepIds, array $uploads): void
    {
        $existing = $product->gallery()->get();
        $removed = $existing->whereNotIn('id', $keepIds);
        Storage::disk(self::DISK)->delete($removed->flatMap(static fn (CatalogMedia $media): array => $media->paths())->all());
        $product->gallery()->whereKey($removed->modelKeys())->delete();

        $types = $existing->mapWithKeys(static fn (CatalogMedia $media): array => [(int) $media->id => $media->type])->all();
        $order = 0;
        $hasPrimary = false;

        // Primary = first image; videos keep their place but are never primary (#114).
        foreach ($keepIds as $id) {
            if (! isset($types[$id])) {
                continue;
            }

            $primary = ! $hasPrimary && $types[$id] === MediaType::Image;
            $hasPrimary = $hasPrimary || $primary;
            $product->gallery()->whereKey($id)->update(['sort_order' => $order, 'is_primary' => $primary]);
            $order++;
        }

        foreach ($uploads as $upload) {
            $type = MediaType::fromUpload($upload);
            $video = $type === MediaType::Video;
            $directory = self::IMAGE_DIRECTORY.'/'.$product->id;

            if ($video) {
                // Videos keep the declared container type (finfo reports some mp4 / mov as octet-stream).
                $mime = in_array($upload->getClientMimeType(), MediaType::VIDEO_MIMES, true) ? $upload->getClientMimeType() : ($upload->getMimeType() ?: $upload->getClientMimeType());
                $path = $upload->storeAs($directory, Str::uuid()->toString().'.'.MediaType::videoExtension($mime), self::DISK);

                if (! is_string($path)) {
                    continue;
                }

                $attributes = ['path' => $path, 'mime_type' => $mime, 'size' => (int) $upload->getSize(), 'conversion_status' => MediaConversionStatus::Pending];
            } else {
                // AVIF main file + sized copies at upload (decision #170).
                $stored = $this->images->store($upload, $directory, self::DISK, ImagePlacement::Product, Str::uuid()->toString());
                $attributes = CatalogMedia::storedImageAttributes($stored);
            }

            $primary = ! $hasPrimary && ! $video;
            $hasPrimary = $hasPrimary || $primary;
            /** @var CatalogMedia $media */
            $media = $product->gallery()->create([
                ...$attributes,
                'type' => $type,
                'disk' => self::DISK,
                'is_primary' => $primary,
                'sort_order' => $order,
            ]);
            $order++;

            if ($video) {
                GenerateVideoPoster::dispatch($media->id);
            }
        }
    }

    private function uniqueSlug(string $source, ?int $ignoreId): string
    {
        $base = Str::slug($source) ?: 'product';
        $slug = $base;
        $suffix = 2;

        while ($this->store->query()->where('slug', $slug)->when($ignoreId !== null, static fn (Builder $query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array<string, string>
     */
    private static function clean(array $values): array
    {
        return array_filter(array_map(static fn (?string $value): string => trim((string) $value), $values), static fn (string $value): bool => $value !== '');
    }
}
