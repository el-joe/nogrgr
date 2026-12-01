<?php

namespace App\Modules\Storefront\Http\Requests\Vendor;

use App\Modules\Platform\Http\Requests\Concerns\ValidatesLogoStyle;
use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Appearance › Logo: image logo — replace (PNG / JPG / WebP / SVG, max 2 MB), keep
 * (logo_keep[] = current) or remove it (no file, current tile removed) — or text logo
 * (wordmark per language, font, colours, shape; ValidatesLogoStyle).
 */
class StoreLogoRequest extends FormRequest
{
    use ValidatesLogoStyle;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('logo_type')) {
            $this->merge(['logo_type' => 'image']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->logoStyleRules(),
            'logo' => [Rule::requiredIf(fn (): bool => $this->input('logo_type') === 'image' && ! $this->keepsCurrent() && app(StoreSettingsService::class)->logoPath() === null), 'nullable', 'array', 'max:1'],
            'logo.*' => ['file', 'mimes:png,jpg,jpeg,webp,avif,svg', 'max:2048'],
            'logo_keep' => ['nullable', 'array', 'max:1'],
            'logo_keep.*' => ['string', 'in:current'],
        ];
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
        return ['logo' => __('content::store_appearance.logo.file'), 'logo.*' => __('content::store_appearance.logo.file')] + $this->logoStyleAttributes();
    }

    public function logoFile(): ?UploadedFile
    {
        $files = $this->file('logo');
        $file = is_array($files) ? ($files[0] ?? null) : $files;

        return $file instanceof UploadedFile ? $file : null;
    }

    public function keepsCurrent(): bool
    {
        return in_array('current', (array) $this->input('logo_keep', []), true);
    }

    /**
     * Image logo, no new file and the current-logo tile was removed: clear the logo.
     */
    public function removesLogo(): bool
    {
        return $this->input('logo_type') === 'image' && $this->logoFile() === null && ! $this->keepsCurrent();
    }
}
