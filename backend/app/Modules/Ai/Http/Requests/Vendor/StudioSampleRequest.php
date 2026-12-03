<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ad Studio step 3: free sample of one voice in one language.
 */
class StudioSampleRequest extends FormRequest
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
            'voice' => ['required', 'string', 'max:40', 'alpha_dash'],
            'locale' => ['required', 'string', Rule::in(array_keys(app(ProductAiTranslationService::class)->storeLanguages()))],
        ];
    }
}
