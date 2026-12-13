<?php

namespace App\Modules\Storefront\Http\Requests\Vendor;

use App\Modules\Catalog\Support\CatalogLocales;
use App\Modules\Storefront\DTOs\Appearance\MenuLinkData;
use App\Modules\Storefront\Enums\BuiltinStoreLink;
use App\Modules\Storefront\Enums\MenuLinkPlacement;
use App\Modules\Storefront\Enums\MenuLinkTarget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Store design › Menus › link create / edit: where (header, a footer column, the footer
 * bottom bar), what (store page, category, product, built-in page or custom URL), label
 * per language (required for products and custom URLs; others fall back to the target's
 * name), on / off. Custom URLs: a store path, http(s), mailto: or tel: — never javascript:.
 */
class MenuLinkRequest extends FormRequest
{
    public const URL_PATTERN = '#^(/(?![/\\\\])\S*|https?://[^\s/$.?\#][^\s]*|mailto:[^\s@]+@[^\s@]+|tel:\+?[0-9 ()\-.]{3,30})$#i';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $url = $this->input('url');
        $ref = $this->input('target_ref.'.$this->input('target_type'));

        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'url' => is_string($url) ? trim($url) : $url,
            // The form has one ref field per target kind; only the chosen kind's value counts.
            'target' => is_scalar($ref) ? trim((string) $ref) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = MenuLinkTarget::tryFrom((string) $this->input('target_type'));

        return [
            ...app(CatalogLocales::class)->rules('label', ['string', 'max:60'], required: $type !== null && ! $type->labelOptional()),
            'placement' => ['required', Rule::enum(MenuLinkPlacement::class)],
            'column_id' => ['nullable', 'required_if:placement,footer', 'integer', Rule::exists('store_menu_columns', 'id')],
            'target_type' => ['required', Rule::enum(MenuLinkTarget::class)],
            'target' => match ($type) {
                MenuLinkTarget::Page => ['required', 'integer', Rule::exists('store_pages', 'id')],
                MenuLinkTarget::Category => ['required', 'string', 'regex:/^(central|store):[1-9]\d{0,18}$/'],
                MenuLinkTarget::Product => ['required', 'integer', 'min:1'],
                MenuLinkTarget::Builtin => ['required', Rule::enum(BuiltinStoreLink::class)],
                default => ['nullable'],
            },
            'url' => [Rule::requiredIf($type === MenuLinkTarget::Custom), 'nullable', 'string', 'max:500', 'regex:'.self::URL_PATTERN],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'label' => __('content::store_menus.links.label'),
            'url' => __('content::store_menus.links.url'),
            'column_id' => __('content::store_menus.links.column'),
            'target_type' => __('content::store_menus.links.target_type'),
            'target' => __('content::store_menus.links.target'),
        ];

        foreach (app(CatalogLocales::class)->codes() as $code) {
            $attributes['label.'.$code] = __('content::store_menus.links.label_locale', ['locale' => strtoupper($code)]);
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['url.regex' => __('content::store_menus.validation.url'), 'target.required' => __('content::store_menus.validation.target')];
    }

    public function toData(): MenuLinkData
    {
        $placement = MenuLinkPlacement::from((string) $this->validated('placement'));
        $type = MenuLinkTarget::from((string) $this->validated('target_type'));

        return new MenuLinkData(
            placement: $placement,
            label: app(CatalogLocales::class)->clean((array) $this->validated('label', [])),
            targetType: $type,
            targetRef: $type === MenuLinkTarget::Custom ? null : (string) $this->validated('target'),
            url: $type === MenuLinkTarget::Custom ? (string) $this->validated('url') : null,
            columnId: $placement === MenuLinkPlacement::Footer ? (int) $this->validated('column_id') : null,
            isActive: (bool) $this->validated('is_active'),
        );
    }
}
