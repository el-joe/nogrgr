<?php

namespace App\Modules\Catalog\Database\Seeders;

use App\Modules\Catalog\DTOs\ProductLabelData;
use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Catalog\Services\ProductLabelService;
use Illuminate\Database\Seeder;

/**
 * Starter product labels (ar / en). Only on a catalogue that never had a label (deleted
 * ones count), so admin edits and removals stay. Assigning them to products is the admin's job.
 */
class ProductLabelSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string}> icon, English, Arabic
     */
    private const LABELS = [
        ['truck', 'Fast delivery', 'توصيل سريع'],
        ['truck-tick', 'Delivered by {delivery_date}', 'يصلك بحلول {delivery_date}'],
        ['clock', 'Delivered after 5 days', 'يصلك بعد 5 أيام'],
        ['gift', 'Free shipping from {free_shipping_min}', 'شحن مجاني ابتداءً من {free_shipping_min}'],
        ['flame', 'Only {stock} left', 'متبقي {stock} فقط'],
        ['return', 'Easy returns', 'إرجاع سهل'],
        ['shield', 'Secure payment', 'دفع آمن'],
    ];

    public function run(ProductLabelService $labels): void
    {
        if (ProductLabel::withTrashed()->exists()) {
            return;
        }

        foreach (self::LABELS as [$icon, $en, $ar]) {
            $labels->create(new ProductLabelData(text: ['en' => $en, 'ar' => $ar], icon: $icon, isActive: true));
        }
    }
}
