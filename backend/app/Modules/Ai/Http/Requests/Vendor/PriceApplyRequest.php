<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Apply to price list" of Fetch AI price data (decision #218): the countries whose saved
 * suggested price is applied (empty = every country with a suggestion).
 */
class PriceApplyRequest extends FormRequest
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
            'country_ids' => ['nullable', 'array', 'max:50'],
            'country_ids.*' => ['integer', 'distinct', 'min:1'],
        ];
    }

    /**
     * @return list<int>|null
     */
    public function countryIds(): ?array
    {
        $ids = array_values(array_map('intval', (array) $this->validated('country_ids', [])));

        return $ids === [] ? null : $ids;
    }
}
