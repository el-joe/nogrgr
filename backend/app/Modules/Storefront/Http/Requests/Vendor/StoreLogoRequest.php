<?php

namespace App\Modules\Storefront\Http\Requests\Vendor;

use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Appearance › Logo: replace the store logo (PNG / JPG / WebP / SVG, max 2 MB), keep it
 * (logo_keep[] = current) or remove it (no file and the current tile removed).
 */
class StoreLogoRequest extends FormRequest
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
            'logo' => [Rule::requiredIf(fn (): bool => ! $this->keepsCurrent() && app(StoreSettingsService::class)->logoPath() === null), 'nullable', 'array', 'max:1'],
            'logo_keep' => ['nullable', 'array', 'max:1'],
            'logo_keep.*' => ['string', 'in:current'],
            'logo.*' => ['file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['logo' => __('content::store_appearance.logo.file'), 'logo.*' => __('content::store_appearance.logo.file')];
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
     * No new file and the current-logo tile was removed: clear the logo.
     */
    public function removesLogo(): bool
    {
        return $this->logoFile() === null && ! $this->keepsCurrent();
    }
}
