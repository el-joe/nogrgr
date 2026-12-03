<?php

namespace App\Shared\Seeding\Demo;

use App\Modules\Catalog\Models\Product;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * `nogrgr:seed-demo --fresh`: removes only what the demo seeder created (rows marked
 * external_source "demo", the DM order prefix, demo.customer* e-mails, known demo promotion
 * keys) so real data and the other QA stores are never touched. Image files stay on disk
 * (they are re-used by key on the next run).
 */
final class DemoPurge
{
    public function __construct(private readonly DemoContext $ctx) {}

    public function run(): void
    {
        $this->ctx->start('Removing previous demo data', 2);
        $demoProductIds = DB::table('products')->where('external_source', CatalogStep::SOURCE)->pluck('id')->all();

        foreach ($this->ctx->tenantSlugs as $slug) {
            $tenant = Tenant::query()->where('slug', $slug)->first();

            if ($tenant instanceof Tenant) {
                $tenant->run(fn () => $this->store($demoProductIds));
            }
        }

        $this->ctx->advance();
        $this->central($demoProductIds);
        $this->ctx->advance();
        $this->ctx->finish();
    }

    /**
     * @param  list<int|string>  $productIds
     */
    private function store(array $productIds): void
    {
        $orders = DB::table('orders')->where('number', 'like', 'DM%')->pluck('id')->all();

        foreach (array_chunk($orders, 500) as $chunk) {
            DB::table('product_reviews')->whereIn('order_id', $chunk)->delete();
            DB::table('order_items')->whereIn('order_id', $chunk)->delete();
            DB::table('orders')->whereIn('id', $chunk)->delete();
        }

        $customers = DB::table('customers')->where('email', 'like', 'demo.customer%@example.com')->pluck('id')->all();
        DB::table('customer_favorites')->whereIn('customer_id', $customers)->delete();
        DB::table('customer_addresses')->whereIn('customer_id', $customers)->delete();
        DB::table('customers')->whereIn('id', $customers)->delete();
        DB::table('store_banners')->where('image_path', 'like', '%/demo-store-%')->delete();
        DB::table('store_coupons')->where('code', 'STORE10')->delete();
        $sales = DB::table('store_flash_sales')->where('title->en', 'Store weekly deals')->pluck('id')->all();
        DB::table('store_flash_sale_products')->whereIn('store_flash_sale_id', $sales)->delete();
        DB::table('store_flash_sales')->whereIn('id', $sales)->delete();

        foreach (array_chunk($productIds, 1000) as $chunk) {
            DB::table('store_products')->whereIn('central_product_id', $chunk)->delete();
        }
    }

    /**
     * @param  list<int|string>  $productIds
     */
    private function central(array $productIds): void
    {
        $morph = array_search(Product::class, Relation::morphMap(), true) ?: Product::class;

        foreach (array_chunk($productIds, 1000) as $chunk) {
            $variants = DB::table('product_variants')->whereIn('product_id', $chunk)->pluck('id')->all();
            DB::table('product_variant_option')->whereIn('product_variant_id', $variants)->delete();
            DB::table('product_variants')->whereIn('product_id', $chunk)->delete();
            DB::table('catalog_media')->where('mediable_type', $morph)->whereIn('mediable_id', $chunk)->delete();
            DB::table('branch_stock')->whereIn('product_id', $chunk)->delete();
            DB::table('product_attribute')->whereIn('product_id', $chunk)->delete();
            DB::table('category_product')->whereIn('product_id', $chunk)->delete();
            DB::table('product_badge_product')->whereIn('product_id', $chunk)->delete();
            DB::table('flash_sale_product')->whereIn('product_id', $chunk)->delete();
            DB::table('products')->whereIn('id', $chunk)->delete();
        }

        $options = DB::table('attributes')->where('external_source', CatalogStep::SOURCE)->pluck('id')->all();
        DB::table('attribute_options')->whereIn('attribute_id', $options)->delete();
        DB::table('attributes')->whereIn('id', $options)->delete();
        DB::table('categories')->where('external_source', CatalogStep::SOURCE)->whereNotNull('parent_id')->delete();
        DB::table('categories')->where('external_source', CatalogStep::SOURCE)->delete();
        DB::table('banners')->where('image_path', 'like', '%/demo-%')->delete();
        DB::table('coupons')->whereIn('code', ['WELCOME10', 'SAVE15', 'TAKE20', 'FREESHIP', 'VIP25', 'SPRING30', 'EXPIRED5'])->delete();
        $sales = DB::table('flash_sales')->whereIn('title->en', ['Electronics flash sale', 'Fashion flash sale', 'Home and kitchen flash sale', 'Weekend beauty flash sale'])->pluck('id')->all();
        DB::table('flash_sale_product')->whereIn('flash_sale_id', $sales)->delete();
        DB::table('flash_sales')->whereIn('id', $sales)->delete();
    }
}
