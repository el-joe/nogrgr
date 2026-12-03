<?php

namespace App\Shared\Seeding\Demo;

use App\Modules\Catalog\Enums\AttributeDisplayType;
use App\Modules\Catalog\Enums\MediaConversionStatus;
use App\Modules\Catalog\Enums\MediaType;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Enums\RecordStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\Branch;
use App\Shared\Media\ImagePlacement;
use App\Shared\Money\Money;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Central catalogue: category tree (parents + sub categories), brand logos, attributes,
 * and the products with variants, prices, stock, SEO fields and gallery images.
 * Bulk inserts in chunks; every row is keyed (category slug, product slug / sku,
 * external_source = "demo") so a re-run only adds what is missing.
 */
final class CatalogStep
{
    public const SOURCE = 'demo';

    private const CHUNK = 400;

    /** Model set => [attribute en, ar]. */
    private const MODEL_ATTRIBUTES = [
        'std' => ['Edition', 'الإصدار'], 'size3' => ['Size', 'المقاس'], 'shoe' => ['Shoe size', 'مقاس الحذاء'], 'storage' => ['Storage', 'السعة'],
        'laptop' => ['Configuration', 'التهيئة'], 'vol' => ['Volume', 'الحجم'], 'pack' => ['Pack', 'العبوة'], 'screen' => ['Screen size', 'حجم الشاشة'],
        'bed' => ['Bed size', 'مقاس السرير'], 'age' => ['Age group', 'الفئة العمرية'], 'weight' => ['Weight', 'الوزن'], 'dim' => ['Dimensions', 'الأبعاد'],
    ];

    /** Brand group => typical shipping weight range in grams. */
    private const WEIGHTS = ['tech' => [150, 2500], 'gaming' => [200, 4000], 'appliance' => [1500, 9000], 'fashion' => [150, 900], 'family' => [200, 2500], 'beauty' => [80, 600], 'furniture' => [5000, 28000], 'kitchen' => [300, 4500], 'sport' => [300, 6000], 'food' => [200, 2000], 'stationery' => [80, 1200], 'luxury' => [50, 600]];

    /** @var array<string, int> */
    private array $categoryIds = [];

    /** @var array<string, array{en: string, ar: string, parent: ?string}> */
    private array $categoryNames = [];

    /** @var array<string, int> */
    private array $attributeIds = [];

    /** @var array<string, int> "<set>:<model key>" => option id */
    private array $optionIds = [];

    public function __construct(private readonly DemoContext $ctx) {}

    public function run(): void
    {
        DB::connection()->disableQueryLog();
        $this->categories();
        $this->brands();
        $this->attributes();
        $this->products();
    }

    /**
     * @return array<string, int> slug => id
     */
    public function categoryIds(): array
    {
        return $this->categoryIds;
    }

    private function categories(): void
    {
        $blueprint = $this->ctx->catalog->categories();
        $this->ctx->start('Categories', count($blueprint));
        $position = 0;

        foreach ($blueprint as $row) {
            $position++;
            $parent = $row['parent'] ?? null;
            $isParent = $parent === null;
            [$descriptionEn, $descriptionAr] = DemoText::category($row['en'], $row['ar'], $isParent);
            $image = $this->ctx->media->import('categories/'.$row['slug'].'.avif', 'catalog/demo/categories', ImagePlacement::Category);
            $attributes = [
                'parent_id' => $parent !== null ? ($this->categoryIds[$parent] ?? null) : null,
                'name' => ['en' => $row['en'], 'ar' => $row['ar']],
                'description' => ['en' => $descriptionEn, 'ar' => $descriptionAr],
                'meta_title' => ['en' => $row['en'].' - Shop online', 'ar' => $row['ar'].' - تسوق أونلاين'],
                'meta_description' => ['en' => $descriptionEn, 'ar' => $descriptionAr],
                'status' => RecordStatus::Active,
                'is_featured' => $isParent && (int) ($row['sort'] ?? $position) <= 8,
                'show_in_menu' => true,
                'sort_order' => (int) ($row['sort'] ?? $position),
                'external_source' => self::SOURCE,
                'external_id' => $position,
            ];

            if ($image !== null) {
                $attributes += ['thumbnail_path' => $image->path, 'thumbnail_avif_path' => $image->path, 'thumbnail_webp_path' => null];
            }

            $category = Category::query()->withTrashed()->where('slug', $row['slug'])->first() ?? new Category(['slug' => $row['slug']]);
            $category->forceFill($attributes);

            if ($category->trashed()) {
                $category->restore();
            }

            $category->save();
            $this->categoryIds[$row['slug']] = (int) $category->id;
            $this->categoryNames[$row['slug']] = ['en' => $row['en'], 'ar' => $row['ar'], 'parent' => $parent];
            $this->ctx->advance();
        }

        $this->ctx->finish();
        $this->ctx->stat('categories', count($blueprint));
    }

    private function brands(): void
    {
        $brands = $this->ctx->catalog->brands();
        $this->ctx->start('Brand logos', count($brands));
        $count = 0;

        foreach ($brands as $brand) {
            $count += $this->ctx->media->import('brands/'.$brand['slug'].'.avif', 'catalog/demo/brands', ImagePlacement::Logo) !== null ? 1 : 0;
            $this->ctx->advance();
        }

        $this->ctx->finish();
        $this->ctx->stat('brands', count($brands));
        $this->ctx->stat('brand logos', $count);
    }

    private function attributes(): void
    {
        $models = $this->ctx->catalog->raw()['model_sets'];
        $now = now();
        $index = 0;

        foreach (self::MODEL_ATTRIBUTES as $set => [$en, $ar]) {
            $index++;
            $existing = DB::table('attributes')->where('external_source', self::SOURCE)->where('external_id', $index)->value('id');
            $attributeId = $existing ?? DB::table('attributes')->insertGetId([
                'name' => json_encode(['en' => $en, 'ar' => $ar], JSON_UNESCAPED_UNICODE), 'display_type' => AttributeDisplayType::Text->value, 'status' => 'active',
                'sort_order' => $index, 'external_source' => self::SOURCE, 'external_id' => $index, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->attributeIds[$set] = (int) $attributeId;

            foreach ($models[$set] ?? [] as $position => $model) {
                $externalId = $index * 100 + $position + 1;
                $optionId = DB::table('attribute_options')->where('external_source', self::SOURCE)->where('external_id', $externalId)->value('id')
                    ?? DB::table('attribute_options')->insertGetId([
                        'attribute_id' => $attributeId, 'name' => json_encode(['en' => $model['en'], 'ar' => $model['ar']], JSON_UNESCAPED_UNICODE), 'is_active' => true,
                        'sort_order' => $position, 'external_source' => self::SOURCE, 'external_id' => $externalId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                $this->optionIds[$set.':'.$model['key']] = (int) $optionId;
            }
        }
    }

    /**
     * Listings (brand x look x model) grouped into products: sets with 3+ models become one
     * product with a variant per model, the rest stay one product per listing.
     *
     * @return list<array{slug: string, listings: list<array<string, mixed>>, set: string, grouped: bool}>
     */
    private function groups(): array
    {
        $archetypes = [];

        foreach ($this->ctx->catalog->archetypes() as $archetype) {
            $archetypes[$archetype['key']] = $archetype;
        }

        $modelSets = $this->ctx->catalog->raw()['model_sets'];
        $groups = [];

        foreach ($this->ctx->catalog->products() as $listing) {
            $set = $archetypes[$listing['archetype']]['models'];
            $grouped = count($modelSets[$set]) >= 3;
            $key = $grouped ? $listing['brand'].'-'.$listing['archetype'].'-'.$listing['look'] : $listing['slug'];
            $groups[$key] ??= ['slug' => $key, 'listings' => [], 'set' => $set, 'grouped' => $grouped];
            $groups[$key]['listings'][] = $listing;
        }

        return array_values($groups);
    }

    private function products(): void
    {
        $groups = $this->groups();

        if ($this->ctx->productLimit !== null) {
            $groups = array_slice($groups, 0, $this->ctx->productLimit);
        }

        $archetypes = [];

        foreach ($this->ctx->catalog->archetypes() as $archetype) {
            $archetypes[$archetype['key']] = $archetype;
        }

        $brands = [];

        foreach ($this->ctx->catalog->brands() as $brand) {
            $brands[$brand['slug']] = $brand;
        }

        $branchId = (int) (Branch::query()->orderBy('id')->value('id') ?? 0);
        $this->ctx->start('Products ('.count($groups).')', count($groups));
        $created = 0;
        $variantsCreated = 0;
        $mediaCreated = 0;
        $morph = array_search(Product::class, Relation::morphMap(), true) ?: Product::class;

        foreach (array_chunk($groups, self::CHUNK, true) as $chunk) {
            $slugs = array_column($chunk, 'slug');
            $existing = DB::table('products')->whereIn('slug', $slugs)->pluck('id', 'slug')->all();
            $rows = [];
            $new = [];
            $now = now();

            foreach ($chunk as $index => $group) {
                if (isset($existing[$group['slug']])) {
                    continue;
                }

                $rows[] = $this->productRow($group, $archetypes, $brands, $now, $index);
                $new[$group['slug']] = $group;
            }

            DB::transaction(function () use ($rows, $new, $branchId, $now, &$existing, &$created, &$variantsCreated): void {
                if ($rows === []) {
                    return;
                }

                DB::table('products')->insert($rows);
                $ids = DB::table('products')->whereIn('slug', array_keys($new))->pluck('id', 'slug')->all();
                $existing += $ids;
                $created += count($ids);
                $categoryRows = [];
                $stockRows = [];
                $attributeRows = [];

                foreach ($new as $slug => $group) {
                    $productId = (int) $ids[$slug];
                    $first = $group['listings'][0];
                    $categoryRows[] = ['category_id' => $this->categoryIds[$first['category']] ?? null, 'product_id' => $productId, 'sort_order' => 0];

                    if (! $group['grouped']) {
                        $stockRows[] = ['branch_id' => $branchId, 'product_id' => $productId, 'product_variant_id' => null, 'variant_key' => 0, 'on_hand' => (int) $first['stock'], 'reserved' => 0, 'created_at' => $now, 'updated_at' => $now];

                        continue;
                    }

                    $attributeRows[] = ['product_id' => $productId, 'attribute_id' => $this->attributeIds[$group['set']]];

                    foreach ($group['listings'] as $position => $listing) {
                        $variantsCreated++;
                        $variantId = DB::table('product_variants')->insertGetId([
                            'product_id' => $productId, 'sku' => $listing['sku'],
                            'title' => json_encode(['en' => $listing['model_en'], 'ar' => $listing['model_ar']], JSON_UNESCAPED_UNICODE),
                            'price' => Money::ofMinor((int) $listing['price_minor'])->minor, 'weight_grams' => null, 'stock' => (int) $listing['stock'],
                            'position' => $position, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                        ]);
                        DB::table('product_variant_option')->insert(['product_variant_id' => $variantId, 'attribute_option_id' => $this->optionIds[$group['set'].':'.$listing['model']]]);
                        $stockRows[] = ['branch_id' => $branchId, 'product_id' => $productId, 'product_variant_id' => $variantId, 'variant_key' => $variantId, 'on_hand' => (int) $listing['stock'], 'reserved' => 0, 'created_at' => $now, 'updated_at' => $now];
                    }
                }

                DB::table('category_product')->insert(array_values(array_filter($categoryRows, static fn (array $row): bool => $row['category_id'] !== null)));
                DB::table('product_attribute')->insertOrIgnore($attributeRows);

                if ($branchId > 0) {
                    DB::table('branch_stock')->insert($stockRows);
                }
            });

            $mediaCreated += $this->media($chunk, $existing, $morph);
            $this->ctx->advance(count($chunk));
        }

        $this->ctx->finish();
        $this->ctx->stat('products added', $created);
        $this->ctx->stat('variants added', $variantsCreated);
        $this->ctx->stat('product images linked', $mediaCreated);
        $this->ctx->stat('products total (demo)', DB::table('products')->where('external_source', self::SOURCE)->count());
    }

    /**
     * @param  array{slug: string, listings: list<array<string, mixed>>, set: string, grouped: bool}  $group
     * @param  array<string, array<string, mixed>>  $archetypes
     * @param  array<string, array<string, mixed>>  $brands
     * @return array<string, mixed>
     */
    private function productRow(array $group, array $archetypes, array $brands, Carbon $now, int $index): array
    {
        $first = $group['listings'][0];
        $archetype = $archetypes[$first['archetype']];
        $brand = $brands[$first['brand']];
        $hash = crc32($group['slug']);
        $category = $this->categoryNames[$first['category']] ?? ['en' => $first['category'], 'ar' => $first['category'], 'parent' => null];
        $nameEn = $group['grouped'] ? "{$brand['en']} {$archetype['en']} - {$first['look_en']}" : $first['name_en'];
        $nameAr = $group['grouped'] ? "{$archetype['ar']} {$brand['ar']} - {$first['look_ar']}" : $first['name_ar'];
        $text = DemoText::product($archetype['brand_group'], $brand['en'], $brand['ar'], $nameEn, $nameAr, $archetype['en'], $archetype['ar'], $category['en'], $category['ar'], $hash);
        [$minWeight, $maxWeight] = self::WEIGHTS[$archetype['brand_group']] ?? [200, 2000];
        $prices = array_map(static fn (array $listing): int => (int) $listing['price_minor'], $group['listings']);
        $price = Money::ofMinor(min($prices));
        $compareAt = $group['grouped'] ? null : $first['compare_at_minor'];
        $effective = $price;
        $base = $compareAt !== null ? Money::ofMinor((int) $compareAt) : $price;
        $stock = array_sum(array_map(static fn (array $listing): int => (int) $listing['stock'], $group['listings']));
        $popular = $hash % 100 < 8;
        $sold = $popular ? 400 + $hash % 2600 : $hash % 160;

        return [
            'slug' => $group['slug'],
            'sku' => $group['grouped'] ? 'DM-'.strtoupper(substr(md5($group['slug']), 0, 10)) : $first['sku'],
            'name' => $this->json(['en' => $nameEn, 'ar' => $nameAr]),
            'summary' => $this->json($text['summary']),
            'description' => $this->json($text['description']),
            'meta_title' => $this->json(['en' => $nameEn.' | '.$category['en'], 'ar' => $nameAr.' | '.$category['ar']]),
            'meta_keywords' => $this->json($text['keywords']),
            'meta_description' => $this->json($text['summary']),
            'status' => ProductStatus::Published->value,
            'delivery_scope' => 'all_zones',
            'assignment_scope' => 'all',
            'base_price' => $base->minor,
            'sale_price' => $compareAt !== null ? $effective->minor : null,
            'cost_price' => $effective->percentage(62)->minor,
            'stock' => $stock,
            'min_stock' => 5,
            'manage_stock' => 1,
            'is_taxable' => 0,
            'requires_shipping' => 1,
            'weight_grams' => $minWeight + $hash % max(1, $maxWeight - $minWeight),
            'factory' => $brand['en'],
            'sold_count' => $sold,
            'sort_order' => 0,
            'published_at' => $now->copy()->subDays($hash % 150)->subMinutes($hash % 1440),
            'external_source' => self::SOURCE,
            'external_id' => 100000 + $index,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Gallery rows for the chunk's products that have none yet (also repairs a partial earlier run).
     *
     * @param  array<string, array{slug: string, listings: list<array<string, mixed>>, set: string, grouped: bool}>  $chunk
     * @param  array<string, int|string>  $ids
     */
    private function media(array $chunk, array $ids, string $morph): int
    {
        $productIds = array_map('intval', array_values(array_intersect_key($ids, array_column($chunk, 'slug', 'slug'))));
        $has = DB::table('catalog_media')->where('mediable_type', $morph)->whereIn('mediable_id', $productIds)->pluck('mediable_id')->flip()->all();
        $rows = [];
        $now = now();

        foreach ($chunk as $group) {
            $productId = (int) ($ids[$group['slug']] ?? 0);

            if ($productId === 0 || isset($has[$productId])) {
                continue;
            }

            $first = $group['listings'][0];
            $keys = array_merge([$first['image']], $first['gallery']);

            foreach ($keys as $position => $key) {
                $stored = $this->ctx->media->import('products/'.$key.'.avif', 'catalog/demo/products', ImagePlacement::Product);

                if ($stored === null) {
                    continue;
                }

                $rows[] = [
                    'mediable_type' => $morph, 'mediable_id' => $productId, 'type' => MediaType::Image->value, 'disk' => $stored->disk, 'path' => $stored->path,
                    'webp_path' => null, 'avif_path' => $stored->path, 'mime_type' => $stored->mime, 'size' => $stored->size, 'width' => $stored->width, 'height' => $stored->height,
                    'conversion_status' => MediaConversionStatus::Done->value, 'is_primary' => $position === 0 ? 1 : 0, 'sort_order' => $position,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 1000) as $batch) {
            DB::table('catalog_media')->insert($batch);
        }

        return count($rows);
    }

    /**
     * @param  array<string, string>  $value
     */
    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
