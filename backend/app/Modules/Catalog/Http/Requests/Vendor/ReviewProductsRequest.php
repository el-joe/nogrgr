<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DTOs\Vendor\ProductReviewData;
use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Foundation\Http\FormRequest;

/**
 * New products review (decision #181): reject or restore the selected central products
 * (one row action or a bulk selection).
 */
class ReviewProductsRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }

    public function toData(): ProductReviewData
    {
        $staff = $this->user('vendor');

        return new ProductReviewData(
            centralIds: array_values(array_unique(array_map('intval', (array) $this->validated('ids', [])))),
            staffId: $staff instanceof VendorStaff ? (int) $staff->getKey() : null,
        );
    }
}
