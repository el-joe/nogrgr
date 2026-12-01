<?php

namespace App\Modules\Catalog\Http\Requests\Vendor;

use App\Modules\Catalog\DTOs\Vendor\InventoryUpdateData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Inventory row edit (VEN-016b, Figma 12:17880): product stock or stock per variant id,
 * the low-stock minimum (min_stock, 0 = use the store threshold) and the manage-stock
 * switch. At least one field is required; missing fields stay unchanged.
 */
class OwnStockRequest extends FormRequest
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
            'stock' => ['required_without_all:variants,min_stock,manage_stock', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['integer', 'min:0', 'max:10000000'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'manage_stock' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function variantStock(): array
    {
        $result = [];

        foreach ((array) $this->validated('variants', []) as $id => $stock) {
            $result[(int) $id] = (int) $stock;
        }

        return $result;
    }

    public function toData(): InventoryUpdateData
    {
        return new InventoryUpdateData(
            stock: $this->filled('stock') ? (int) $this->validated('stock') : null,
            variantStock: $this->variantStock(),
            minStock: $this->filled('min_stock') ? (int) $this->validated('min_stock') : null,
            manageStock: $this->has('manage_stock') && $this->input('manage_stock') !== null ? $this->boolean('manage_stock') : null,
        );
    }
}
