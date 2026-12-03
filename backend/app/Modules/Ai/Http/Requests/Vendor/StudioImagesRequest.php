<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\Enums\VideoAdFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ad Studio step 4: "Generate 2 more" AI scenes (format + size of the ad) or "Upload" one
 * image (jpg / png / webp, at most 10 MB).
 */
class StudioImagesRequest extends FormRequest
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
        if ($this->routeIs('*.studio.upload')) {
            return [
                'product_id' => ['required', 'integer', 'min:1'],
                'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240'],
            ];
        }

        return [
            'product_id' => ['required', 'integer', 'min:1'],
            'format' => ['required', Rule::enum(VideoAdFormat::class)],
            'aspect' => ['nullable', Rule::in(StudioAdRequest::VIDEO_ASPECTS)],
            'count' => ['nullable', 'integer', 'between:1,2'],
            'offset' => ['nullable', 'integer', 'between:0,50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['image' => (string) __('ai::ad_studio.studio.images.upload')];
    }
}
