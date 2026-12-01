<?php

namespace App\Modules\Identity\Http\Requests\Vendor;

use App\Modules\Identity\DataTables\VendorCustomersDataTable;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Enums\CustomerSegment;
use App\Shared\DataTables\DataTableFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of Vendor › Customers (list data + CSV export, Figma 12:15544): search, status
 * (AccountStatus), segment (CustomerSegment), joined from / to.
 */
class VendorCustomerListRequest extends FormRequest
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
            'search' => ['nullable'],
            'search.value' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            'segment' => ['nullable', Rule::enum(CustomerSegment::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function filters(): array
    {
        $filters = DataTableFilters::fromRequest($this, VendorCustomersDataTable::FILTERS);

        if (isset($filters['search']) && is_string($filters['search'])) {
            $filters['search'] = mb_substr($filters['search'], 0, 100);
        }

        return $filters;
    }
}
