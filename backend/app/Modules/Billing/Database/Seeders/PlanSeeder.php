<?php

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Enums\PlanFeature;
use App\Modules\Billing\Enums\PlanLimit;
use App\Modules\Billing\Enums\PlanStatus;
use App\Modules\Billing\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Starter subscription plans of a fresh install (USD minor units, decision: USD-only billing).
 * Create-only: a plan that already exists (matched by its English name) is never touched, so
 * re-running on production keeps every price / limit the admin edited. A limit of null is
 * unlimited; the three plans cover every PlanLimit / PlanFeature case.
 */
class PlanSeeder extends Seeder
{
    /**
     * @var list<array{name: array<string, string>, description: array<string, string>, highlights: array<string, string>, icon: string, monthly: int, yearly: int, trial: int, limits: array<string, int|null>, features: list<PlanFeature>}>
     */
    private function definitions(): array
    {
        return [
            [
                'name' => ['en' => 'Starter', 'ar' => 'المبتدئ'],
                'description' => ['en' => 'Launch your first store', 'ar' => 'أطلق متجرك الأول'],
                'highlights' => ['en' => "Up to 500 products\n2 staff accounts\nAI translation", 'ar' => "حتى 500 منتج\nحسابان للموظفين\nترجمة بالذكاء الاصطناعي"],
                'icon' => 'rocket',
                'monthly' => 2900,
                'yearly' => 29000,
                'trial' => 14,
                'limits' => [
                    'products' => 500, 'categories' => 25, 'staff' => 2, 'languages' => 2, 'countries' => 3, 'banners' => 10,
                    'orders_per_month' => 300, 'ai_calls' => 100, 'image_searches' => 50, 'ai_logos' => 2, 'ai_ads' => 5,
                    'ai_social_runs' => 10, 'ai_price_runs' => 10, 'ai_social_history_days' => 30, 'ai_price_history_days' => 30,
                ],
                'features' => [PlanFeature::AiTranslation],
            ],
            [
                'name' => ['en' => 'Growth', 'ar' => 'النمو'],
                'description' => ['en' => 'For growing stores', 'ar' => 'للمتاجر النامية'],
                'highlights' => ['en' => "Up to 5,000 products\n5 staff accounts\nMobile app\nAI translation and social posts", 'ar' => "حتى 5,000 منتج\n5 حسابات للموظفين\nتطبيق الجوال\nترجمة ومنشورات اجتماعية بالذكاء الاصطناعي"],
                'icon' => 'star',
                'monthly' => 5900,
                'yearly' => 58800,
                'trial' => 14,
                'limits' => [
                    'products' => 5000, 'categories' => 100, 'staff' => 5, 'languages' => 4, 'countries' => 10, 'banners' => 40,
                    'orders_per_month' => 3000, 'ai_calls' => 1000, 'image_searches' => 500, 'ai_logos' => 10, 'ai_ads' => 30,
                    'ai_social_runs' => 100, 'ai_price_runs' => 100, 'ai_social_history_days' => 90, 'ai_price_history_days' => 90,
                ],
                'features' => [PlanFeature::AiTranslation, PlanFeature::AiSocialPosts, PlanFeature::MobileApp],
            ],
            [
                'name' => ['en' => 'Scale', 'ar' => 'التوسع'],
                'description' => ['en' => 'Unlimited catalogue, every feature', 'ar' => 'كتالوج غير محدود وكل الميزات'],
                'highlights' => ['en' => "Unlimited products and orders\nUnlimited staff\nMobile app and custom themes\nAll AI tools", 'ar' => "منتجات وطلبات غير محدودة\nموظفون بلا حد\nتطبيق الجوال وقوالب مخصصة\nكل أدوات الذكاء الاصطناعي"],
                'icon' => 'crown',
                'monthly' => 14900,
                'yearly' => 149000,
                'trial' => 0,
                'limits' => [],
                'features' => [PlanFeature::AiTranslation, PlanFeature::AiSocialPosts, PlanFeature::CustomThemes, PlanFeature::MobileApp],
            ],
        ];
    }

    public function run(): void
    {
        foreach ($this->definitions() as $index => $definition) {
            if (Plan::query()->where('name->en', $definition['name']['en'])->exists()) {
                continue;
            }

            $limits = [];

            foreach (PlanLimit::cases() as $limit) {
                $limits[$limit->value] = $definition['limits'][$limit->value] ?? null;
            }

            Plan::query()->create([
                'name' => $definition['name'],
                'description' => $definition['description'],
                'highlights' => $definition['highlights'],
                'icon' => $definition['icon'],
                'status' => PlanStatus::Active,
                'monthly_price_minor' => $definition['monthly'],
                'yearly_price_minor' => $definition['yearly'],
                'currency' => 'USD',
                'trial_days' => $definition['trial'],
                'sort_order' => $index,
                'limits' => $limits,
                'features' => array_map(static fn (PlanFeature $feature): string => $feature->value, $definition['features']),
            ]);
        }
    }
}
