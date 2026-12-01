<?php

namespace App\Modules\Commerce\Http\Requests\Vendor;

use App\Modules\Commerce\DataTables\VendorOrdersDataTable;
use App\Modules\Commerce\Enums\OrderKind;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Enums\PaymentStatus;
use App\Shared\DataTables\DataTableFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of Vendor › Orders (list data + CSV report, Figma 12:15191 filter panel):
 * search, status (OrderStatus), payment (PaymentStatus), gateway, kind (OrderKind),
 * from / to (placed date). DataTables protocol keys are read by DataTableFilters.
 */
class VendorOrderListRequest extends FormRequest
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
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'payment' => ['nullable', Rule::enum(PaymentStatus::class)],
            'gateway' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_\-]+$/i'],
            'kind' => ['nullable', Rule::enum(OrderKind::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function filters(): array
    {
        $filters = DataTableFilters::fromRequest($this, VendorOrdersDataTable::FILTERS);

        if (isset($filters['search']) && is_string($filters['search'])) {
            $filters['search'] = mb_substr($filters['search'], 0, 100);
        }

        return $filters;
    }
}
