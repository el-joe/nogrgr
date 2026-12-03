<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\Enums\VideoAdFormat;
use App\Modules\Ai\Enums\VideoAdGoal;
use App\Modules\Ai\Enums\VideoAdPlacement;
use App\Modules\Ai\Services\Product\ProductAiTranslationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ad Studio step 2 "Regenerate script": the step 1 choices the script is written for.
 */
class StudioScriptRequest extends FormRequest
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
            'product_id' => ['required', 'integer', 'min:1'],
            'format' => ['required', Rule::enum(VideoAdFormat::class)],
            'duration' => ['required', 'integer', Rule::in(StudioAdRequest::DURATIONS)],
            'locale' => ['required', 'string', Rule::in(array_keys(app(ProductAiTranslationService::class)->storeLanguages()))],
            'goal' => ['required', Rule::enum(VideoAdGoal::class)],
            'placements' => ['nullable', 'array', 'max:5'],
            'placements.*' => [Rule::enum(VideoAdPlacement::class)],
        ];
    }
}
