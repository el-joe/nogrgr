<?php

namespace App\Modules\Commerce\Http\Requests\Vendor;

use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareCheckData;
use App\Modules\Commerce\Services\Promotions\VendorPromotionPageService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Live check of the store flash-sale form (VEN-041a): the fields typed so far. Lenient on
 * purpose — a half-filled form answers "no warning" instead of a validation error; the
 * save request validates.
 */
class FlashSaleShareCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $discount = $this->input('discount_percentage');

        $this->merge(['discount_percentage' => is_string($discount) ? trim(str_replace('%', '', $discount)) : $discount]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'products' => ['nullable', 'array', 'max:1000'],
            'products.*' => ['string', 'max:40'],
            'country_ids' => ['nullable', 'array', 'max:300'],
            'country_ids.*' => ['integer'],
        ];
    }

    public function toData(): FlashSaleShareCheckData
    {
        $keys = array_values(array_unique(array_filter((array) $this->validated('products', []), 'is_string')));

        return new FlashSaleShareCheckData(
            percentage: (float) ($this->validated('discount_percentage') ?? 0),
            products: app(VendorPromotionPageService::class)->resolveRefs($keys) ?? [],
            countryIds: array_values(array_map('intval', (array) $this->validated('country_ids', []))),
        );
    }
}
