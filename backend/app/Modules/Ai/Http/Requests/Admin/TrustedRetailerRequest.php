<?php

namespace App\Modules\Ai\Http\Requests\Admin;

use App\Modules\Ai\DTOs\TrustedRetailerData;
use App\Modules\Ai\Services\PriceFinder\TrustedRetailerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / edit a trusted retailer: country, display name and the retailer's domain
 * (a pasted URL is reduced to its host).
 */
class TrustedRetailerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('domain'))) {
            $this->merge(['domain' => TrustedRetailerService::normalizeDomain($this->input('domain'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'domain' => ['required', 'string', 'max:190', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'country_id' => (string) __('ai::retailers.fields.country'),
            'name' => (string) __('ai::retailers.fields.name'),
            'domain' => (string) __('ai::retailers.fields.domain'),
        ];
    }

    public function payload(): TrustedRetailerData
    {
        return new TrustedRetailerData(
            countryId: (int) $this->validated('country_id'),
            name: trim((string) $this->validated('name')),
            domain: (string) $this->validated('domain'),
            isActive: $this->boolean('is_active'),
        );
    }
}
