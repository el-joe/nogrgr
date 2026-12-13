<?php

namespace App\Modules\Storefront\Http\Requests\Vendor;

use App\Modules\Catalog\Support\CatalogLocales;
use App\Modules\Storefront\DTOs\Appearance\MenuColumnData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Store design › Menus › footer column create / rename: title per language (ar + en).
 */
class MenuColumnRequest extends FormRequest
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
        return app(CatalogLocales::class)->rules('title', ['string', 'max:40']);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['title' => __('content::store_menus.columns.title_field')];

        foreach (app(CatalogLocales::class)->codes() as $code) {
            $attributes['title.'.$code] = __('content::store_menus.columns.title_locale', ['locale' => strtoupper($code)]);
        }

        return $attributes;
    }

    public function toData(): MenuColumnData
    {
        return new MenuColumnData(app(CatalogLocales::class)->clean((array) $this->validated('title')));
    }
}
