<?php

namespace App\Modules\Localization\Http\Requests\Admin;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Support\AiActions;
use App\Modules\Localization\Enums\TextDirection;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\Language;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (code required; unique among active languages — an inactive ISO row with the code is
 * set up in place, QA-DEC-009) and edit (code fixed) of a central language.
 * One USD price per language (decision #45), required only for an active paid language
 * (ar / en and free languages have none, decision #184).
 */
class LanguageRequest extends FormRequest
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
        $language = $this->route('language');
        $creating = ! $language instanceof Language;
        $core = ! $creating && $language->isCore();

        return [
            'code' => $creating
                ? ['required', 'string', 'max:12', 'regex:/^[a-z]{2,3}(-[a-zA-Z0-9]{2,8})?$/', Rule::unique(Language::class, 'code')->where('is_active', true)]
                : ['prohibited'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'max:100'],
            'name.ar' => ['required', 'string', 'max:100'],
            'native_name' => ['required', 'string', 'max:100'],
            'direction' => ['required', Rule::enum(TextDirection::class)],
            'flag' => ['nullable', 'string', 'size:2', 'alpha'],
            'is_active' => ['required', 'boolean'],
            'is_free' => $core ? ['prohibited'] : ['sometimes', 'boolean'],
            // A free language has no price; a paid one needs one while it is active (decision #184,
            // QA-DEC-010: switching a language off never asks for a price).
            'price' => match (true) {
                $core => ['prohibited'],
                $this->boolean('is_free') || ! $this->boolean('is_active') => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999'],
                default => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999'],
            },
            'generate' => ['sometimes', 'boolean'],
            'country_ids' => ['nullable', 'array'],
            'country_ids.*' => ['integer', Rule::exists(Country::class, 'id')],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * "Save and generate with AI" is refused with the provider's reason when the
     * admin-translation action cannot run (decision #187) — the button is disabled too.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('generate')) {
                    return;
                }

                $reason = AiActions::reason(AiAction::AdminTranslation);

                if ($reason !== null) {
                    $validator->errors()->add('generate', $reason);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.unique' => __('localization::admin.languages.code_taken')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('localization::admin.languages.fields.code'),
            'name.en' => __('localization::admin.fields.name_en'),
            'name.ar' => __('localization::admin.fields.name_ar'),
            'native_name' => __('localization::admin.languages.fields.native_name'),
            'direction' => __('localization::admin.languages.fields.direction'),
            'flag' => __('localization::admin.languages.fields.flag'),
            'price' => __('localization::admin.languages.fields.price'),
            'country_ids' => __('localization::admin.languages.fields.countries'),
            'sort_order' => __('localization::admin.fields.sort_order'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $language = $this->route('language');

        return [
            ...$this->validated(),
            'code' => $language instanceof Language ? $language->code : (string) $this->validated('code'),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => (int) $this->validated('sort_order'),
            'price' => $this->filled('price') && ! $this->boolean('is_free') ? (string) $this->validated('price') : null,
            'is_free' => $this->boolean('is_free'),
        ];
    }

    /**
     * "Save and generate with AI": queue the catalogue + static texts runs after saving.
     */
    public function wantsGeneration(): bool
    {
        return $this->boolean('generate') && $this->boolean('is_active');
    }
}
