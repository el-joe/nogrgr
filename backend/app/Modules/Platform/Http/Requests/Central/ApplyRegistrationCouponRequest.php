<?php

namespace App\Modules\Platform\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Payment step (WEB-016c) › affiliate promo code. Upper-cased like the stored codes;
 * RegistrationCouponService checks it against the plan price and the sign-up e-mail.
 */
class ApplyRegistrationCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('coupon'))) {
            $this->merge(['coupon' => mb_strtoupper(trim($this->input('coupon')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'coupon' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9_-]+$/'],
        ];
    }

    public function code(): string
    {
        return (string) $this->validated('coupon');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['coupon' => __('platform::signup.payment.coupon.label')];
    }
}
