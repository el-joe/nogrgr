<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Fetch prices" of Fetch AI price data (decision #218): the selling countries to search
 * (the controller keeps only the store's selling countries) and whether the product image
 * may be used to identify the product.
 */
class PriceBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'country_ids' => ['required', 'array', 'min:1', 'max:50'],
            'country_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'include_image' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['country_ids.required' => (string) __('ai::actions.price.pick_country'), 'country_ids.min' => (string) __('ai::actions.price.pick_country')];
    }

    /**
     * @return list<int>
     */
    public function countryIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('country_ids', [])));
    }
}
