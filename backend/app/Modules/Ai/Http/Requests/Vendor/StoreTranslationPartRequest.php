<?php

namespace App\Modules\Ai\Http\Requests\Vendor;

use App\Modules\Ai\Enums\StoreTranslationScope;
use App\Modules\Billing\Services\InvoiceCheckoutService;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Models\PaymentGateway;
use App\Modules\Localization\DTOs\CustomTranslationRunData;
use App\Modules\Localization\Services\CustomTranslationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Translate your content" (decision #199): one store language, the chosen parts (every
 * part = the whole store) and, while the admin's price per language run is above zero, a
 * vendor-payment gateway (USD). The service checks that the language is one of the store's.
 */
class StoreTranslationPartRequest extends FormRequest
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
        $paid = ! app(CustomTranslationService::class)->isFree();
        $codes = $paid ? app(InvoiceCheckoutService::class)->gateways()->map(static fn (PaymentGateway $gateway): string => $gateway->code->value)->all() : [];

        return [
            'language_code' => ['required', 'string', 'regex:/^[a-z]{2,3}([_-][A-Za-z]{2,4})?$/'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'distinct', Rule::enum(StoreTranslationScope::class)],
            'gateway' => $paid ? ['required', 'string', Rule::in($codes)] : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'language_code' => (string) __('ai::ai_translation.parts.language'),
            'scopes' => (string) __('ai::ai_translation.parts.scope'),
            'gateway' => (string) __('ai::ai_translation.purchase.gateway'),
        ];
    }

    public function payload(): CustomTranslationRunData
    {
        $scopes = array_values(array_map(static fn (string $value): StoreTranslationScope => StoreTranslationScope::from($value), (array) $this->validated('scopes')));
        $gateway = $this->validated('gateway');

        return new CustomTranslationRunData(
            languageCode: strtolower((string) $this->validated('language_code')),
            // Every part ticked = the whole store (null sections, as a purchase run).
            sections: count($scopes) === count(StoreTranslationScope::cases()) ? null : StoreTranslationScope::sectionValues($scopes),
            gateway: is_string($gateway) ? PaymentGatewayCode::from($gateway) : null,
        );
    }
}
