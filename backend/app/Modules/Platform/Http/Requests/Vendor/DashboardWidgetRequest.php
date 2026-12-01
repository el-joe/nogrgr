<?php

namespace App\Modules\Platform\Http\Requests\Vendor;

use App\Modules\Reporting\Enums\DashboardPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of one dashboard widget: ?period= (performance), ?country= (performance display
 * currency / storefront preview scope).
 */
class DashboardWidgetRequest extends FormRequest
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
            'period' => ['nullable', Rule::enum(DashboardPeriod::class)],
            'country' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function period(): DashboardPeriod
    {
        return DashboardPeriod::fromQuery($this->validated()['period'] ?? null);
    }

    public function country(): ?string
    {
        $country = $this->validated()['country'] ?? null;

        return is_string($country) && $country !== '' ? $country : null;
    }

    /**
     * Selling country id when the country is numeric (performance currency conversion).
     */
    public function countryId(): ?int
    {
        return filter_var($this->country(), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }
}
