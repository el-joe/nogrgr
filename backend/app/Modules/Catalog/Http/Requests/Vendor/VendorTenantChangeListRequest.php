<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DataTables\Vendor\VendorTenantChangesDataTable;
use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Shared\DataTables\DataTableFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the vendor "store changes" requests tab: status, type.
 */
class VendorTenantChangeListRequest extends FormRequest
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
            'status' => ['nullable', Rule::enum(TenantChangeStatus::class)],
            'type' => ['nullable', Rule::enum(TenantChangeType::class)],
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function filters(): array
    {
        return DataTableFilters::fromRequest($this, VendorTenantChangesDataTable::FILTERS);
    }
}
