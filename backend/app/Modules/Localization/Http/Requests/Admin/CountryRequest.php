<?php

namespace App\Modules\Localization\Http\Requests\Admin;

use App\Modules\Localization\Enums\Continent;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Models\Language;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Edit of an ISO country: names, phone code, default currency, main language, region, active,
 * store setup quick pick + its order (decision #203: only an active country can be a quick pick).
 */
class CountryRequest extends FormRequest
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
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'max:100'],
            'name.ar' => ['required', 'string', 'max:100'],
            'phone_code' => ['nullable', 'string', 'regex:/^\+?[0-9]{1,4}(-[0-9]{1,4})?$/'],
            'currency_code' => ['nullable', 'string', Rule::exists(Currency::class, 'code')],
            'language_code' => ['nullable', 'string', Rule::exists(Language::class, 'code')],
            'continent' => ['nullable', Rule::enum(Continent::class)],
            'is_active' => ['required', 'boolean'],
            'is_quick_pick' => ['nullable', 'boolean'],
            'quick_pick_order' => ['nullable', 'required_if_accepted:is_quick_pick', 'integer', 'min:1', 'max:999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('is_quick_pick') && ! $this->boolean('is_active') && ! $validator->errors()->has('is_active')) {
                    $validator->errors()->add('is_quick_pick', __('localization::admin.countries.quick_pick_inactive'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name.en' => __('localization::admin.fields.name_en'),
            'name.ar' => __('localization::admin.fields.name_ar'),
            'phone_code' => __('localization::admin.countries.fields.phone_code'),
            'currency_code' => __('localization::admin.countries.fields.currency'),
            'language_code' => __('localization::admin.countries.fields.language'),
            'continent' => __('localization::admin.countries.fields.region'),
            'is_quick_pick' => __('localization::admin.countries.fields.quick_pick'),
            'quick_pick_order' => __('localization::admin.countries.fields.quick_pick_order'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            ...$this->validated(),
            'phone_code' => $this->filled('phone_code') ? (string) $this->validated('phone_code') : null,
            'currency_code' => $this->filled('currency_code') ? (string) $this->validated('currency_code') : null,
            'language_code' => $this->filled('language_code') ? (string) $this->validated('language_code') : null,
            'continent' => $this->filled('continent') ? (string) $this->validated('continent') : null,
            'is_active' => $this->boolean('is_active'),
            'is_quick_pick' => $this->boolean('is_quick_pick'),
            'quick_pick_order' => $this->boolean('is_quick_pick') && $this->filled('quick_pick_order') ? (int) $this->validated('quick_pick_order') : null,
        ];
    }
}
