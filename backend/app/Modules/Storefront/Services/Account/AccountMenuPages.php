<?php

namespace App\Modules\Storefront\Services\Account;

use App\Modules\Commerce\DTOs\Promotions\PromotionCoupon;
use App\Modules\Commerce\Enums\CouponStatus;
use App\Modules\Commerce\Enums\CouponType;
use App\Modules\Commerce\Models\CustomerCreditEntry;
use App\Modules\Commerce\Services\Account\CustomerCreditService;
use App\Modules\Commerce\Services\Account\SavedPaymentMethodService;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Commerce\Services\Promotions\CouponCatalog;
use App\Modules\Commerce\Services\Promotions\CouponEligibilityService;
use App\Modules\Engagement\Models\ProductReview;
use App\Modules\Engagement\Services\BrowsingHistoryService;
use App\Modules\Engagement\Services\Reviews\ReviewService;
use App\Modules\Identity\Models\Customer;
use App\Modules\Storefront\DTOs\Catalog\ProductCardData;
use App\Modules\Storefront\Services\Catalog\ProductCards;
use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\PaymentMethodBadges;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * View data of the account menu pages beyond orders / returns / wishlist: Your reviews,
 * Credit balance, Coupons & offers, Browsing history, Payment methods. Every page reads
 * its module service (Engagement / Commerce); amounts are USD minor units shown in the
 * visitor's display currency.
 */
class AccountMenuPages
{
    public const REVIEWS_PER_PAGE = 10;

    public const CREDIT_PER_PAGE = 15;

    public function __construct(
        private readonly ReviewService $reviews,
        private readonly CustomerCreditService $credit,
        private readonly CouponCatalog $coupons,
        private readonly CouponEligibilityService $eligibility,
        private readonly BrowsingHistoryService $history,
        private readonly SavedPaymentMethodService $methods,
        private readonly StorefrontGatewayService $gateways,
        private readonly ProductIndex $index,
        private readonly ProductCards $cards,
        private readonly StorefrontContext $context,
    ) {}

    /**
     * @return array{page: LengthAwarePaginator<int, ProductReview>, rows: list<array<string, mixed>>, waiting: list<array<string, mixed>>}
     */
    public function reviews(Customer $customer, int $page): array
    {
        $paginator = $this->reviews->forCustomer($customer, self::REVIEWS_PER_PAGE, $page);
        $rows = [];

        foreach ($paginator->items() as $review) {
            $entry = $this->index->entry($review->store_product_id);
            $rows[] = [
                'id' => $review->id,
                'rating' => $review->rating,
                'title' => $review->title,
                'comment' => $review->comment,
                'status' => $review->status->value,
                'note' => $review->moderation_note,
                'date' => $review->created_at,
                'name' => $review->orderItem?->name ?? $entry?->name ?? '',
                'image' => $review->orderItem?->image_url ?? $entry?->image,
                'url' => $entry !== null ? $this->cards->card($entry)->url : null,
            ];
        }

        $waiting = $this->reviews->awaitingReview($customer)->map(fn ($line): array => [
            'name' => $line->name,
            'image' => $line->image_url,
            'order' => route('storefront.orders.show', $line->order->uuid),
            'date' => $line->order->delivered_at ?? $line->created_at,
        ])->all();

        return ['page' => $paginator, 'rows' => $rows, 'waiting' => $waiting];
    }

    /**
     * @return array{balance: string, has_balance: bool, entries: list<array<string, mixed>>, page: LengthAwarePaginator<int, CustomerCreditEntry>}
     */
    public function credit(Customer $customer, int $page): array
    {
        $balance = $this->credit->balance($customer);
        $paginator = $this->credit->history($customer, self::CREDIT_PER_PAGE, $page);

        return [
            'balance' => $this->context->formatMoney($balance),
            'has_balance' => $balance->isPositive(),
            'page' => $paginator,
            'entries' => collect($paginator->items())->map(fn ($entry): array => [
                'type' => $entry->type->value,
                'credit' => $entry->amount_minor->isPositive(),
                'amount' => ($entry->amount_minor->isPositive() ? '+' : '-').$this->context->formatMoney($entry->amount_minor->abs()),
                'balance' => $this->context->formatMoney($entry->balance_after_minor),
                'note' => $entry->note,
                'date' => $entry->created_at,
            ])->all(),
        ];
    }

    /**
     * Offers the customer can use now (active store + central coupons for the shopping country)
     * and the ones already used up by them.
     *
     * @return array{available: list<array<string, mixed>>, used: list<array<string, mixed>>}
     */
    public function coupons(Customer $customer): array
    {
        $available = [];
        $used = [];

        foreach ($this->coupons->all($this->context->countryId()) as $coupon) {
            $usage = $this->eligibility->usage($coupon);
            $mine = $this->eligibility->customerUsage($coupon, $customer->id);

            if ($coupon->status($usage) !== CouponStatus::Active) {
                continue;
            }

            $row = $this->couponRow($coupon, $mine);

            if ($coupon->perCustomerLimit !== null && $mine >= $coupon->perCustomerLimit) {
                $used[] = $row;
            } elseif (! $coupon->firstOrderOnly || $mine === 0) {
                $available[] = $row;
            }
        }

        return ['available' => $available, 'used' => $used];
    }

    /**
     * @return array{cards: list<ProductCardData>, total: int}
     */
    public function history(Customer $customer): array
    {
        $cards = [];

        foreach ($this->history->forCustomer($customer) as $entry) {
            $indexed = $this->index->entry($entry->store_product_id);

            if ($indexed !== null) {
                $cards[] = ['card' => $this->cards->card($indexed), 'viewed_at' => $entry->viewed_at];
            }
        }

        return ['cards' => $cards, 'total' => count($cards)];
    }

    /**
     * @return array{methods: list<array<string, mixed>>, accepted: list<array{name: string, badges: list<array{key: string, label: string, icon: string}>}>}
     */
    public function paymentMethods(Customer $customer): array
    {
        $accepted = [];

        foreach ($this->gateways->options() as $option) {
            $accepted[] = ['name' => $option->name, 'badges' => PaymentMethodBadges::resolve($option->paymentMethods)];
        }

        return [
            'methods' => $this->methods->forCustomer($customer)->map(fn ($method): array => [
                'id' => $method->id,
                'brand' => $method->brand,
                'last4' => $method->last4,
                'expiry' => sprintf('%02d/%02d', $method->exp_month, $method->exp_year % 100),
                'expired' => $method->isExpired(),
                'default' => $method->is_default,
            ])->all(),
            'accepted' => $accepted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function couponRow(PromotionCoupon $coupon, int $usedByMe): array
    {
        $value = match ($coupon->type) {
            CouponType::Percentage => rtrim(rtrim(number_format($coupon->percentage, 2, '.', ''), '0'), '.').'%',
            CouponType::Fixed => $coupon->amount !== null ? $this->context->formatMoney($coupon->amount) : '',
            CouponType::FreeShipping => null,
        };

        return [
            'code' => $coupon->code,
            'name' => $coupon->name,
            'type' => $coupon->type->value,
            'value' => $value,
            'min_spend' => $coupon->minSpend->isPositive() ? $this->context->formatMoney($coupon->minSpend) : null,
            'max_discount' => $coupon->type === CouponType::Percentage && $coupon->maxDiscount?->isPositive() ? $this->context->formatMoney($coupon->maxDiscount) : null,
            'ends_at' => $coupon->endsAt,
            'first_order_only' => $coupon->firstOrderOnly,
            'used' => $usedByMe,
        ];
    }
}
