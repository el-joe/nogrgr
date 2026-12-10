<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DTOs\Vendor\CategoryChangeData;
use App\Modules\Catalog\Services\Vendor\StoreCategoryChangeService;
use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Request category change" (Vendor › Categories): central top-level categories the store
 * does not sell yet to add (category_ids) and / or ones it sells to remove (remove_ids), at
 * least one of them, + an optional reason for the admin. Removing every category is allowed
 * (decision #197, same as Settings › General). Refused beyond the plan's categories quota
 * (decision #201, StoreCategoryQuota; pending additions count).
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
        $service = app(StoreCategoryChangeService::class);

        return [
            'category_ids' => ['nullable', 'array', 'max:50'],
            'category_ids.*' => ['integer', 'distinct', Rule::in(array_keys($service->addOptions()))],
            'remove_ids' => ['nullable', 'array', 'max:50'],
            'remove_ids.*' => ['integer', 'distinct', Rule::in($service->removableIds())],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->ids('category_ids') === [] && $this->ids('remove_ids') === []) {
                    $validator->errors()->add('category_ids', (string) __('catalog::taxonomy.change_request.nothing_selected'));

                    return;
                }

                $error = app(StoreCategoryChangeService::class)->quotaError($this->ids('category_ids'), $this->ids('remove_ids'));

                if ($error !== null) {
                    $validator->errors()->add('category_ids', $error);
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
            'category_ids' => (string) __('catalog::taxonomy.change_request.categories'),
            'category_ids.*' => (string) __('catalog::taxonomy.change_request.categories'),
            'remove_ids' => (string) __('catalog::taxonomy.change_request.categories'),
            'remove_ids.*' => (string) __('catalog::taxonomy.change_request.categories'),
            'reason' => (string) __('catalog::taxonomy.change_request.reason'),
        ];
    }

    public function toData(): CategoryChangeData
    {
        $staff = $this->user('vendor');
        $reason = trim((string) $this->validated('reason', ''));

        return new CategoryChangeData(
            add: $this->ids('category_ids'),
            reason: $reason !== '' ? $reason : null,
            submittedBy: $staff instanceof VendorStaff ? (string) $staff->name : null,
            remove: $this->ids('remove_ids'),
        );
    }

    /**
     * @return list<int>
     */
    private function ids(string $key): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $this->input($key, []), 'is_numeric'))));
    }
}
