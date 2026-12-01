<?php

namespace App\Modules\Platform\Services;

use App\Modules\Affiliates\Exceptions\AffiliateRuleException;
use App\Modules\Affiliates\Services\PromoCodeService;
use App\Modules\Billing\Enums\BillingTerm;
use App\Modules\Billing\Models\Plan;
use App\Modules\Platform\Exceptions\PlatformRuleException;
use App\Modules\Platform\Models\VendorRegistration;
use App\Modules\Platform\Repositories\Contracts\VendorRegistrationRepositoryContract;
use App\Shared\Services\BaseService;
use Illuminate\Support\Str;

/**
 * Affiliate promo code on the paid sign-up payment step (BA R3, old applyCoupon):
 *   apply()       validates through Affiliates PromoCodeService (code, plan price, e-mail)
 *                 and stores the code + the discount (USD minor units) on the registration
 *   remove()      drops it
 *   revalidate()  runs again right before the charge; a code that stopped being valid
 *                 is dropped and the visitor sees the full price before paying
 * The stored code (meta `affiliate_promo_code`) is what Affiliates ConversionService
 * attributes the store to; the discount lowers the prepaid first invoice only.
 */
class RegistrationCouponService extends BaseService
{
    public const META_CODE = 'affiliate_promo_code';

    public const META_DISCOUNT = 'coupon_discount_minor';

    public function __construct(
        private readonly PromoCodeService $promoCodes,
        private readonly VendorRegistrationRepositoryContract $registrations,
    ) {}

    /**
     * @return int the discount in USD minor units
     *
     * @throws AffiliateRuleException
     * @throws PlatformRuleException
     */
    public function apply(VendorRegistration $registration, string $code): int
    {
        $price = $this->planPriceMinor($registration);
        $promo = $this->promoCodes->validateForSignup($code, $price, $registration->email);
        $discount = $promo->discountFor($price);

        if ($discount <= 0) {
            throw AffiliateRuleException::promoCodeInvalid();
        }

        $this->registrations->update($registration, [
            'meta' => [...($registration->meta ?? []), self::META_CODE => Str::upper($promo->code), self::META_DISCOUNT => $discount],
        ]);

        return $discount;
    }

    public function remove(VendorRegistration $registration): void
    {
        $this->registrations->update($registration, [
            'meta' => array_diff_key($registration->meta ?? [], array_flip([self::META_CODE, self::META_DISCOUNT])),
        ]);
    }

    /**
     * Server-side re-check before the charge. Returns false (code dropped) when the code
     * is no longer valid or its discount changed, so the caller stops and re-shows totals.
     */
    public function revalidate(VendorRegistration $registration): bool
    {
        $code = $registration->couponCode();

        if ($code === null) {
            return true;
        }

        try {
            $price = $this->planPriceMinor($registration);
            $promo = $this->promoCodes->validateForSignup($code, $price, $registration->email);
        } catch (AffiliateRuleException|PlatformRuleException) {
            $this->remove($registration);

            return false;
        }

        if ($promo->discountFor($price) !== $registration->couponDiscountMinor()) {
            $this->remove($registration);

            return false;
        }

        return true;
    }

    /**
     * @throws PlatformRuleException
     */
    private function planPriceMinor(VendorRegistration $registration): int
    {
        $plan = $registration->plan;

        if (! $plan instanceof Plan) {
            throw PlatformRuleException::paymentUnavailable();
        }

        return $plan->priceFor($registration->term ?? BillingTerm::Monthly)->minor;
    }
}
