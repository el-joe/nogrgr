<?php

use App\Modules\Billing\Models\Plan;
use App\Modules\Platform\Enums\RegistrationStatus;
use App\Modules\Platform\Models\VendorRegistration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/*
| Shared set-up for the B-REG registration parity tests (decision #160).
*/

if (! function_exists('parityRegistration')) {
    /**
     * A registration behind a fresh completion token (account step pending unless overridden).
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: VendorRegistration, 1: string}
     */
    function parityRegistration(array $attributes = []): array
    {
        $token = Str::random(48);
        $registration = VendorRegistration::factory()->create(array_merge([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(3),
            'status' => RegistrationStatus::Incomplete,
            'owner_name' => null,
            'store_name' => null,
            'slug' => null,
        ], $attributes));

        return [$registration, $token];
    }

    /**
     * A registration whose account step is done, on the given plan.
     *
     * @return array{0: VendorRegistration, 1: string}
     */
    function parityStoreStep(?Plan $plan = null, array $attributes = []): array
    {
        return parityRegistration(array_merge([
            'owner_name' => 'Mohamed Saleh',
            'password' => 'secret-pass-123',
            'plan_id' => ($plan ?? Plan::factory()->create())->id,
        ], $attributes));
    }

    function parityLink(string $token, ?Carbon $expiresAt = null): string
    {
        return URL::temporarySignedRoute('central.register.complete', $expiresAt ?? now()->addDays(3), ['token' => $token]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function parityStorePayload(string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'store_name' => 'Megz Kids',
            'slug' => 'megz-'.Str::lower(Str::random(8)),
            'domain_type' => 'subdomain',
            'custom_domain' => '',
            'profit_percent' => '25',
        ], $overrides);
    }
}
