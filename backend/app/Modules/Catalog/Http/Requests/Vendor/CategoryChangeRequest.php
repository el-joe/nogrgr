<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DTOs\Vendor\CategoryChangeData;
use App\Modules\Catalog\Services\Vendor\StoreCategoryChangeService;
use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Request category change" (Vendor › Categories): central top-level categories the store
 * does not sell yet + an optional reason for the admin.
 */
class CategoryChangeRequest extends FormRequest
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
            'category_ids' => ['required', 'array', 'min:1', 'max:50'],
            'category_ids.*' => ['integer', 'distinct', Rule::in(array_keys(app(StoreCategoryChangeService::class)->addOptions()))],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'category_ids' => (string) __('catalog::taxonomy.change_request.categories'),
            'category_ids.*' => (string) __('catalog::taxonomy.change_request.categories'),
            'reason' => (string) __('catalog::taxonomy.change_request.reason'),
        ];
    }

    public function toData(): CategoryChangeData
    {
        $staff = $this->user('vendor');
        $reason = trim((string) $this->validated('reason', ''));

        return new CategoryChangeData(
            add: array_values(array_map('intval', (array) $this->validated('category_ids'))),
            reason: $reason !== '' ? $reason : null,
            submittedBy: $staff instanceof VendorStaff ? (string) $staff->name : null,
        );
    }
}
