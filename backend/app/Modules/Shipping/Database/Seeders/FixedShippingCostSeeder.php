<?php

namespace App\Modules\Shipping\Database\Seeders;

use App\Modules\Localization\Models\Country;
use App\Modules\Shipping\Models\FixedShippingCost;
use App\Modules\Shipping\Services\FixedShippingCostService;
use Illuminate\Database\Seeder;

/**
 * Starter fixed shipping rates (USD per gram). Only while no rate exists, so admin rates
 * stay. These change displayed prices: review them in Admin › Shipping before selling.
 */
class FixedShippingCostSeeder extends Seeder
{
    /**
     * @var array<string, string> iso2 => USD per gram
     */
    private const RATES = ['SA' => '0.002000', 'AE' => '0.002000', 'EG' => '0.003500'];

    public function run(FixedShippingCostService $service): void
    {
        if (FixedShippingCost::query()->exists()) {
            return;
        }

        $countries = Country::query()->whereIn('iso2', array_keys(self::RATES))->pluck('id', 'iso2');

        if ($countries->isEmpty()) {
            return;
        }

        foreach ($countries as $iso2 => $countryId) {
            FixedShippingCost::query()->create(['country_id' => $countryId, 'price_per_gram' => self::RATES[$iso2]]);
        }

        // One catalogue recompute for all rates (queued).
        $service->recomputeCatalog();
    }
}
