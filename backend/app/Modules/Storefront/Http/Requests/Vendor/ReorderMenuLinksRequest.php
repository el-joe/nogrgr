<?php

namespace App\Modules\Storefront\Http\Requests\Vendor;

use App\Modules\Storefront\Enums\MenuLinkPlacement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Drag & drop order of the header links, a footer column's links (column_id; links dragged
 * in from another column move there) or the bottom-bar links: {placement, column_id?, ids}.
 */
class ReorderMenuLinksRequest extends FormRequest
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
            'placement' => ['required', Rule::enum(MenuLinkPlacement::class)],
            'column_id' => ['nullable', 'required_if:placement,footer', 'integer', 'min:1'],
            'ids' => ['present', 'array', 'max:100'],
            'ids.*' => ['integer', 'distinct', 'min:1'],
        ];
    }

    public function placement(): MenuLinkPlacement
    {
        return MenuLinkPlacement::from((string) $this->validated('placement'));
    }

    public function columnId(): ?int
    {
        return $this->placement() === MenuLinkPlacement::Footer ? (int) $this->validated('column_id') : null;
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values(array_map('intval', (array) $this->validated('ids')));
    }
}
