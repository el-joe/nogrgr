<?php

namespace App\Modules\Commerce\DTOs\Promotions;

use App\Shared\Money\Money;

/**
 * One product a store flash sale would sell at a loss for the store: the worst country
 * (and variant) of the product, the discount of one unit and the store's share after it.
 */
final readonly class FlashSaleShareWarning
{
    public function __construct(
        public string $key,
        public string $product,
        public ?string $variant,
        public string $country,
        public Money $profit,
        public Money $discount,
        public Money $share,
        public int $countries,
    ) {}

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'product' => $this->product,
            'variant' => $this->variant,
            'country' => $this->country,
            'profit' => $this->profit->format(),
            'discount' => $this->discount->format(),
            'share' => $this->share->format(),
            'countries' => $this->countries,
            'text' => $this->text(),
        ];
    }

    public function text(): string
    {
        return __('commerce::vendor_promotions.flash_sales.share_warning.line', [
            'product' => $this->variant !== null ? $this->product.' ('.$this->variant.')' : $this->product,
            'country' => $this->country,
            'profit' => $this->profit->format(),
            'discount' => $this->discount->format(),
            'share' => $this->share->format(),
        ]);
    }
}
