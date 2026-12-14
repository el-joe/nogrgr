<?php

namespace App\Modules\Commerce\Http\Requests\Vendor;

use App\Modules\Catalog\Support\CatalogLocales;
use App\Modules\Commerce\DTOs\FlashSaleData;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareCheckData;
use App\Modules\Commerce\DTOs\Promotions\ProductRef;
use App\Modules\Commerce\Http\Requests\Vendor\Concerns\ConfirmsNegativeShare;
use App\Modules\Commerce\Services\Promotions\FlashSaleShareCheck;
use App\Modules\Commerce\Services\Promotions\VendorPromotionPageService;
use App\Shared\Media\BannerSize;
use App\Shared\Media\Rules\BannerImageSize;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Store flash sale create / edit (VEN-041a, Figma 87:111915): title per language,
 * discount % (1–99), dates, countries (the store's selling countries), products the
 * store sells (typed keys "central:<central id>" / "own:<store product id>", ≥ 1),
 * banner image, active. A percent that turns the store's share negative on a picked
 * product needs `confirm_negative_share` (ConfirmsNegativeShare).
 */
class StoreFlashSaleRequest extends FormRequest
{
    use ConfirmsNegativeShare;

    /**
     * @var list<ProductRef>|null
     */
    private ?array $refs = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $discount = $this->input('discount_percentage');

        $this->merge([
            'discount_percentage' => is_string($discount) ? trim(str_replace('%', '', $discount)) : $discount,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...app(CatalogLocales::class)->rules('title', ['string', 'max:120']),
            'discount_percentage' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:99'],
            'dates_from' => ['required', 'date_format:Y-m-d'],
            'dates_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:dates_from'],
            'products' => ['required', 'array', 'min:1', 'max:1000', function (string $attribute, mixed $value, Closure $fail): void {
                $keys = array_values(array_filter((array) $value, 'is_string'));
                $this->refs = count($keys) === count((array) $value) ? app(VendorPromotionPageService::class)->resolveRefs($keys) : null;

                if ($this->refs === null) {
                    $fail(__('validation.exists', ['attribute' => __('commerce::flash_sales.fields.products')]));
                }
            }],
            'products.*' => ['string', 'distinct', 'max:40'],
            'country_ids' => ['nullable', 'array'],
            'country_ids.*' => ['integer', 'distinct', Rule::in(array_keys(app(VendorPromotionPageService::class)->countries()))],
            /* Optional banner; when set, a desktop AND a phone image of the standard flash sale size (decision #214). */
            'banner' => [$this->hasBanner('mobile_banner') && ! $this->hasBanner('banner') ? 'required' : 'nullable', 'array', 'max:1'],
            'banner.*' => ['image', 'mimes:jpg,jpeg,png,webp,avif', 'max:8192', new BannerImageSize(BannerSize::FlashSale, 'desktop')],
            'banner_keep' => ['nullable', 'array'],
            'mobile_banner' => [$this->hasBanner('banner') && ! $this->hasBanner('mobile_banner') ? 'required' : 'nullable', 'array', 'max:1'],
            'mobile_banner.*' => ['image', 'mimes:jpg,jpeg,png,webp,avif', 'max:8192', new BannerImageSize(BannerSize::FlashSale, 'phone')],
            'mobile_banner_keep' => ['nullable', 'array'],
            'is_active' => ['boolean'],
            self::CONFIRM_FIELD => ['nullable', 'boolean'],
        ];
    }

    protected function passedValidation(): void
    {
        // An inactive sale discounts nothing, and an on / off switch alone does not change any share.
        if (! $this->boolean('is_active') || $this->shareInputsUnchanged()) {
            return;
        }

        $this->requireNegativeShareConfirmation(fn (): array => app(FlashSaleShareCheck::class)->warnings(new FlashSaleShareCheckData(
            (float) $this->validated('discount_percentage'),
            $this->refs ?? [],
            array_values(array_map('intval', (array) $this->validated('country_ids', []))),
        )));
    }

    /**
     * Edit whose discount, products and countries (the share check inputs) are as stored.
     */
    private function shareInputsUnchanged(): bool
    {
        $id = filter_var($this->route('flashSale'), FILTER_VALIDATE_INT);

        if ($id === false || $this->refs === null) {
            return false;
        }

        $sale = app(VendorPromotionPageService::class)->findSale($id)->loadMissing(['productRows', 'countryRows']);
        $stored = $sale->productRows->map(static fn ($row): string => $row->product_source->value.':'.$row->product_id)->sort()->values()->all();
        $sent = array_map(static fn (ProductRef $ref): string => $ref->key(), $this->refs);
        sort($sent);
        $storedCountries = $sale->countryRows->pluck('country_id')->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
        $countries = array_values(array_map('intval', (array) $this->validated('country_ids', [])));
        sort($countries);

        // Switching a stored-off sale on is checked: it was never scanned while off.
        return $sale->is_active
            && (float) $sale->discount_percentage === (float) $this->validated('discount_percentage')
            && $stored === $sent
            && $storedCountries === $countries;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'title' => __('commerce::flash_sales.fields.title'),
            'discount_percentage' => __('commerce::flash_sales.fields.discount'),
            'dates_from' => __('commerce::flash_sales.fields.starts'),
            'dates_to' => __('commerce::flash_sales.fields.ends'),
            'products' => __('commerce::flash_sales.fields.products'),
            'country_ids' => __('commerce::flash_sales.fields.countries'),
            'country_ids.*' => __('commerce::flash_sales.fields.countries'),
            'banner' => __('commerce::flash_sales.fields.banner'),
            'banner.*' => __('commerce::flash_sales.fields.banner'),
            'mobile_banner' => __('ui.banner_image.phone'),
            'mobile_banner.*' => __('ui.banner_image.phone'),
        ];

        foreach (app(CatalogLocales::class)->codes() as $code) {
            $attributes['title.'.$code] = __('commerce::flash_sales.fields.title_locale', ['locale' => strtoupper($code)]);
        }

        return $attributes;
    }

    public function toData(): FlashSaleData
    {
        $banner = $this->file('banner');
        $upload = is_array($banner) ? ($banner[0] ?? null) : $banner;
        $keep = (array) $this->input('banner_keep', []) !== [];

        return new FlashSaleData(
            title: app(CatalogLocales::class)->clean((array) $this->validated('title')),
            discountPercentage: (float) $this->validated('discount_percentage'),
            startsAt: CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('dates_from'))?->startOfDay() ?? CarbonImmutable::now(),
            endsAt: CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('dates_to'))?->endOfDay() ?? CarbonImmutable::now(),
            isActive: (bool) $this->validated('is_active'),
            countryIds: array_values(array_map('intval', (array) $this->validated('country_ids', []))),
            products: $this->refs ?? [],
            banner: $upload instanceof UploadedFile ? $upload : null,
            removeBanner: $upload === null && ! $keep && $this->route('flashSale') !== null,
            mobileBanner: self::firstUpload($this->file('mobile_banner')),
        );
    }

    /**
     * A new upload or a kept existing image in the `banner` / `mobile_banner` field.
     */
    private function hasBanner(string $field): bool
    {
        return self::firstUpload($this->file($field)) !== null || (array) $this->input($field.'_keep', []) !== [];
    }

    private static function firstUpload(mixed $files): ?UploadedFile
    {
        $file = is_array($files) ? ($files[0] ?? null) : $files;

        return $file instanceof UploadedFile ? $file : null;
    }
}
