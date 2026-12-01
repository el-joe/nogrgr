<?php

namespace App\Modules\Platform\Http\Requests\Vendor;

use App\Modules\Platform\Http\Requests\Concerns\ValidatesLogoStyle;
use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

/**
 * Store logo (setup checklist logo step): an image logo (raster only: an SVG served from
 * the store's own host could carry script; kept when no new file is sent) or a text logo
 * (ValidatesLogoStyle).
 */
class UploadStoreLogoRequest extends FormRequest
{
    use ValidatesLogoStyle;

    public const MAX_KB = 2048;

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
            ...$this->logoStyleRules(),
            'logo' => [
                Rule::requiredIf(fn (): bool => $this->input('logo_type') === 'image' && app(StoreSettingsService::class)->logoPath() === null),
                'nullable',
                File::image()->types(['png', 'jpg', 'jpeg', 'webp'])->max(self::MAX_KB)->dimensions(Rule::dimensions()->minWidth(64)->minHeight(64)->maxWidth(4000)->maxHeight(4000)),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('logo_type')) {
            $this->merge(['logo_type' => 'image']);
        }
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateLogoText($validator)];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['logo' => __('platform::onboarding.logo.field')] + $this->logoStyleAttributes();
    }
}
