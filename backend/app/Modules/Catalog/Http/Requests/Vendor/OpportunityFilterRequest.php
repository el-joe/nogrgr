<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\Services\Vendor\StoreCatalogService;
use Illuminate\Validation\Rule;

/**
 * Today's chances data endpoint (VEN-015): the vendor catalog list filters plus the header
 * "Select your country" chip (`country` = one of the store's selling countries).
 */
class OpportunityFilterRequest extends ListFilterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'country' => ['nullable', 'integer', Rule::in(array_keys(app(StoreCatalogService::class)->sellingCountryOptions()))],
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function filters(): array
    {
        $filters = parent::filters();
        $country = $this->validated('country');

        if ($country !== null && $country !== '') {
            $filters['country'] = (string) (int) $country;
        }

        return $filters;
    }
}
