<?php

namespace App\Modules\Catalog\Http\Requests\Admin;

use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Modules\Localization\Models\Country;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Which list of a badge the hub is showing / changing: `?country=<id>` = that country's
 * own list, missing or 0 = the "All countries" list (decision #173: a country without
 * its own list shows the all-countries one).
 */
class BadgeCountryRequest extends FormRequest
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
            'country' => ['nullable', 'integer', 'min:0', Rule::when((int) $this->query('country') > 0, [Rule::exists(Country::class, 'id')->where('is_active', true)])],
        ];
    }

    /**
     * Only the query string is read, so a form field can never switch the list.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return ['country' => $this->query('country')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['country' => __('catalog::badges.fields.country')];
    }

    public function countryId(): int
    {
        return (int) ($this->validated('country') ?? ProductBadgeAssignment::ALL_COUNTRIES);
    }
}
