<?php

namespace App\Modules\Integrations\Database\Seeders;

use App\Modules\Integrations\Enums\IntegrationSection;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Repositories\Contracts\PaymentGatewayRepositoryContract;
use App\Modules\Integrations\Repositories\Contracts\SettingsRepositoryContract;
use Illuminate\Database\Seeder;

/**
 * Platform defaults kept in the database (decision #69): the business settings
 * (billing, commerce, domains, affiliates) get their documented default for every
 * key that has none yet, and every payment gateway has an inactive row so the admin
 * list is complete. Create-only: values the admin saved are never overwritten, and no
 * secret / credential is ever written.
 */
class IntegrationDefaultsSeeder extends Seeder
{
    public function run(SettingsRepositoryContract $settings, PaymentGatewayRepositoryContract $gateways): void
    {
        foreach (IntegrationSection::business() as $section) {
            $missing = [];

            foreach ($section->fields() as $field) {
                if ($field->isSecret() || $field->default === null || $settings->has($section->value, $field->key)) {
                    continue;
                }

                $missing[$field->key] = $field->default;
            }

            if ($missing !== []) {
                $settings->put($section->value, $missing);
            }
        }

        $gateways->ensure(PaymentGatewayCode::cases());
    }
}
