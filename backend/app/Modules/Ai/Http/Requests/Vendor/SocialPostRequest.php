<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\DTOs\SocialPostRequestData;
use App\Modules\Ai\Enums\SocialPlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Generate social media posts": platforms, store languages (checked against the store's
 * enabled languages by the service) and the optional AI image.
 */
class SocialPostRequest extends FormRequest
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
            'platforms' => ['required', 'array', 'min:1', 'max:'.count(SocialPlatform::cases())],
            'platforms.*' => ['required', 'string', 'distinct', Rule::enum(SocialPlatform::class)],
            'locales' => ['required', 'array', 'min:1', 'max:20'],
            'locales.*' => ['required', 'string', 'distinct', 'regex:/^[a-z]{2,3}([_-][A-Za-z]{2,4})?$/'],
            'with_image' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['platforms' => (string) __('ai::tools.social.platform'), 'locales' => (string) __('ai::tools.social.language')];
    }

    public function payload(): SocialPostRequestData
    {
        return new SocialPostRequestData(
            platforms: array_values(array_map(static fn (string $value): SocialPlatform => SocialPlatform::from($value), (array) $this->validated('platforms'))),
            locales: array_values(array_map('strval', (array) $this->validated('locales'))),
            withImage: $this->boolean('with_image'),
        );
    }
}
