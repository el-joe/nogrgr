<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Vendor Share modal (VEN-010d, decision #218): storefront language of the link (one of the
 * store's languages), the tracking switch and the message that goes with the link.
 */
class ShareLinksRequest extends FormRequest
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
            'locale' => ['required', 'string', Rule::in(array_keys(app(ProductAiTranslationService::class)->storeLanguages()))],
            'tracking' => ['nullable', 'boolean'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
