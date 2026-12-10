<?php

use App\Modules\Catalog\Database\Seeders\ProductLabelSeeder;
use App\Modules\Catalog\Models\ProductLabel;
use App\Modules\Localization\Database\Seeders\CountrySeeder;
use App\Modules\Localization\Database\Seeders\LanguageSeeder;
use App\Modules\Shipping\Database\Seeders\FixedShippingCostSeeder;
use App\Modules\Shipping\Jobs\RecomputeFixedShippingCosts;
use App\Modules\Shipping\Models\FixedShippingCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
    $this->seed([CountrySeeder::class, LanguageSeeder::class]);
});

it('seeds starter labels once and never brings deleted ones back', function (): void {
    $this->seed(ProductLabelSeeder::class);
    expect(ProductLabel::count())->toBe(7);

    ProductLabel::query()->get()->each->delete();
    $this->seed(ProductLabelSeeder::class);

    expect(ProductLabel::count())->toBe(0);
});

it('seeds fixed shipping rates once, keeping admin changes', function (): void {
    $this->seed(FixedShippingCostSeeder::class);
    expect(FixedShippingCost::count())->toBe(3);
    Queue::assertPushed(RecomputeFixedShippingCosts::class, 1);

    FixedShippingCost::query()->update(['price_per_gram' => '0.009']);
    $this->seed(FixedShippingCostSeeder::class);

    expect(FixedShippingCost::count())->toBe(3)
        ->and(FixedShippingCost::query()->value('price_per_gram'))->toBe('0.009000');
});
