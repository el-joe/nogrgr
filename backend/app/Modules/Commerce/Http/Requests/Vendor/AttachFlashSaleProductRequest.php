<?php

namespace App\Modules\Commerce\Http\Requests\Vendor;

use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareCheckData;
use App\Modules\Commerce\Http\Requests\Vendor\Concerns\ConfirmsNegativeShare;
use App\Modules\Commerce\Services\Promotions\FlashSaleShareCheck;
use App\Modules\Commerce\Services\Promotions\VendorPromotionPageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * VEN-041b: the store flash sale a product is added to (one of the sales that have not
 * ended). A sale whose percent turns the store's share on this product negative needs
 * `confirm_negative_share` (ConfirmsNegativeShare).
 */
class AttachFlashSaleProductRequest extends FormRequest
{
    use ConfirmsNegativeShare;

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
            'flash_sale_id' => ['required', 'integer', Rule::in(app(VendorPromotionPageService::class)->openSales()->modelKeys())],
            self::CONFIRM_FIELD => ['nullable', 'boolean'],
        ];
    }

    protected function passedValidation(): void
    {
        $pages = app(VendorPromotionPageService::class);
        $sale = $pages->findSale($this->saleId())->loadMissing('countryRows');
        $product = filter_var($this->route('product'), FILTER_VALIDATE_INT);

        if ($product === false) {
            return;
        }

        $this->requireNegativeShareConfirmation(fn (): array => app(FlashSaleShareCheck::class)->warnings(new FlashSaleShareCheckData(
            (float) $sale->discount_percentage,
            [$pages->ref($pages->findProduct($product))],
            $sale->countryRows->pluck('country_id')->map(static fn ($id): int => (int) $id)->all(),
        )));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['flash_sale_id' => __('commerce::vendor_promotions.flash_sales.attach.sale')];
    }

    public function saleId(): int
    {
        return (int) $this->validated('flash_sale_id');
    }
}
