<?php

namespace App\Modules\Localization\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH {is_quick_pick: 0|1} sent by the countries list quick-pick switch (<x-ui::switch url>, decision #203).
 */
class ToggleQuickPickRequest extends FormRequest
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
            'is_quick_pick' => ['required', 'boolean'],
        ];
    }

    public function quickPick(): bool
    {
        return $this->boolean('is_quick_pick');
    }
}
