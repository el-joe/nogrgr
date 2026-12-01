<?php

namespace App\Modules\Platform\Http\Requests\Central;

use App\Modules\Platform\Enums\ComplianceAccountType;
use App\Modules\Platform\Services\VendorRegistrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Complete registration › account step (WEB-018): owner name, password and account type
 * (individual / company, as the old registration asked; carried into the compliance
 * profile at provisioning). The token travels in the body; the controller re-checks it.
 * The terms box is only required when sign-up did not record the acceptance already.
 */
class CompleteRegistrationAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }

        if (! $this->filled('account_type')) {
            $this->merge(['account_type' => ComplianceAccountType::Individual->value]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:128'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'confirmed', Password::defaults()],
            'account_type' => ['required', Rule::enum(ComplianceAccountType::class)],
            'terms' => $this->termsAlreadyAccepted() ? ['nullable'] : ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('platform::register.account.name'),
            'password' => __('platform::register.account.password'),
            'account_type' => __('platform::register.account.account_type'),
            'terms' => __('platform::register.account.terms_attribute'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['terms.accepted' => __('platform::register.account.terms_required')];
    }

    private function termsAlreadyAccepted(): bool
    {
        $token = $this->input('token');

        return is_string($token)
            && app(VendorRegistrationService::class)->resolveToken($token)?->hasAcceptedTerms() === true;
    }
}
