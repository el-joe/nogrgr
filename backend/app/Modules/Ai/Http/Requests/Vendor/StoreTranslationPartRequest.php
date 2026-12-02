<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\DTOs\StoreTranslationPartData;
use App\Modules\Ai\Enums\StoreTranslationScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Translate one part" of the store into one of its languages (the service checks that the
 * language is one the store owns).
 */
class StoreTranslationPartRequest extends FormRequest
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
            'language_code' => ['required', 'string', 'regex:/^[a-z]{2,3}([_-][A-Za-z]{2,4})?$/'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'distinct', Rule::enum(StoreTranslationScope::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['language_code' => (string) __('ai::ai_translation.parts.language'), 'scopes' => (string) __('ai::ai_translation.parts.scope')];
    }

    public function payload(): StoreTranslationPartData
    {
        return new StoreTranslationPartData(
            languageCode: strtolower((string) $this->validated('language_code')),
            scopes: array_values(array_map(static fn (string $value): StoreTranslationScope => StoreTranslationScope::from($value), (array) $this->validated('scopes'))),
        );
    }
}
