<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\Enums\NewProductTab;
use App\Shared\DataTables\DataTableFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Vendor › Products › New products (decision #181): the tab (pending | rejected) plus the
 * list filters (search, category).
 */
class NewProductListRequest extends FormRequest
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
            'tab' => ['nullable', Rule::enum(NewProductTab::class)],
            'category_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function tab(): NewProductTab
    {
        return NewProductTab::tryFrom((string) $this->validated('tab')) ?? NewProductTab::Pending;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function filters(): array
    {
        $filters = DataTableFilters::fromRequest($this, ['search', 'category_id']);

        if (isset($filters['search']) && is_string($filters['search'])) {
            $filters['search'] = mb_substr($filters['search'], 0, 100);
        }

        return $filters;
    }
}
