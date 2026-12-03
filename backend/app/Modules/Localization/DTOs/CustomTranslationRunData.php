<?php

namespace App\Modules\Localization\DTOs;

use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Shared\DTOs\BaseDTO;

/**
 * A custom AI translation run of the store's own content (decision #199): the store
 * language to translate into, the run sections (null = the whole store) and, when the
 * admin's price is above zero, the gateway that pays it.
 */
final class CustomTranslationRunData extends BaseDTO
{
    /**
     * @param  list<string>|null  $sections
     */
    public function __construct(
        public readonly string $languageCode,
        public readonly ?array $sections = null,
        public readonly ?PaymentGatewayCode $gateway = null,
    ) {}
}
