<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The vendor's edited text of a saved social post.
 */
class SocialPostUpdateRequest extends FormRequest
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
        return ['text' => ['required', 'string', 'max:3000']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['text' => (string) __('ai::tools.social.caption')];
    }
}
