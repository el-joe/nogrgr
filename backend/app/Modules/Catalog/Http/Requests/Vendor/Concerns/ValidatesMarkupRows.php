<?php

namespace App\Modules\Catalog\Http\Requests\Vendor\Concerns;

use App\Modules\Commerce\Enums\ProfitType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Per-row store markups (`pricing`: variantKey => country key => {profit_type, profit_value};
 * variantKey = "product" or a central variant id, country key = id or "default"). Used by
 * the product edit pricing tab and the price list modal. A percentage is 0–1000 % (#162), a
 * fixed amount (USD) 0–1,000,000.
 */
trait ValidatesMarkupRows
{
    /**
     * @return array<string, mixed>
     */
    protected function markupRowRules(): array
    {
        return [
            'pricing' => ['nullable', 'array', 'max:500'],
            'pricing.*' => ['array', 'max:300'],
            'pricing.*.*' => ['array'],
            'pricing.*.*.profit_type' => ['required', Rule::enum(ProfitType::class)],
            'pricing.*.*.profit_value' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    protected function markupRowChecks(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('pricing', []) as $variantKey => $rows) {
                    foreach ((array) $rows as $key => $row) {
                        $field = "pricing.{$variantKey}.{$key}.profit_value";

                        if (is_array($row) && ($row['profit_type'] ?? null) === ProfitType::Percentage->value
                            && is_numeric($row['profit_value'] ?? null) && (float) $row['profit_value'] > 1000
                            && ! $validator->errors()->has($field)) {
                            $validator->errors()->add($field, (string) __('validation.max.numeric', ['attribute' => __('catalog::vendor.price_list.profit'), 'max' => 1000]));
                        }
                    }
                }
            },
        ];
    }
}
