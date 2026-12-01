<?php

use App\Modules\Platform\DTOs\RegistrationStoreData;
use App\Modules\Platform\Enums\ComplianceAccountType;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Models\ComplianceProfile;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\VendorRegistrationService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

require_once __DIR__.'/RegistrationParityHelpers.php';

/*
| B-REG (decision #160): account type individual / company on the account step (WEB-018),
| carried into the store's compliance profile at provisioning.
*/

/**
 * @return array<string, mixed>
 */
function accountTypePayload(string $token, array $overrides = []): array
{
    return array_merge([
        'token' => $token,
        'name' => 'Mona Ali',
        'password' => 'Secret-pass-123!',
        'password_confirmation' => 'Secret-pass-123!',
        'terms' => '1',
    ], $overrides);
}

it('shows the account type choice with individual selected by default', function (): void {
    [, $token] = parityRegistration();

    $this->get(parityLink($token))
        ->assertOk()
        ->assertSee('data-segment="account_type"', false)
        ->assertSee('name="account_type" value="individual"', false)
        ->assertSee('name="account_type" value="company"', false)
        ->assertSee(__('platform::register.account.account_type_company'));
});

it('stores the company account type on the registration', function (): void {
    [$registration, $token] = parityRegistration();

    $this->post(route('central.register.complete.account'), accountTypePayload($token, ['account_type' => 'company']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($registration->fresh()->accountType())->toBe(ComplianceAccountType::Company);
});

it('defaults to individual when the field is not sent', function (): void {
    [$registration, $token] = parityRegistration();

    $this->post(route('central.register.complete.account'), accountTypePayload($token))->assertSessionHasNoErrors();

    expect($registration->fresh()->accountType())->toBe(ComplianceAccountType::Individual);
});

it('rejects an unknown account type', function (): void {
    [$registration, $token] = parityRegistration();

    $this->post(route('central.register.complete.account'), accountTypePayload($token, ['account_type' => 'charity']))
        ->assertSessionHasErrors('account_type');

    expect($registration->fresh()->owner_name)->toBeNull();
});

it('seeds a draft compliance profile with the account type when the store is created', function (): void {
    Queue::fake();
    [$registration] = parityStoreStep(attributes: ['meta' => ['account_type' => 'company']]);

    $tenant = app(VendorRegistrationService::class)->complete($registration, new RegistrationStoreData('Megz', 'megz-'.Str::lower(Str::random(6))));

    $profile = ComplianceProfile::withoutTenantScope()->where('tenant_id', $tenant->id)->sole();

    expect($profile->account_type)->toBe(ComplianceAccountType::Company)
        ->and($profile->status)->toBe(ComplianceStatus::Draft)
        ->and($profile->owner_name)->toBe('Mohamed Saleh');
});

it('creates no compliance profile for a store created without an account type', function (): void {
    Queue::fake();
    [$registration] = parityStoreStep();

    $tenant = app(VendorRegistrationService::class)->complete($registration, new RegistrationStoreData('Megz', 'megz-'.Str::lower(Str::random(6))));

    expect(Tenant::query()->find($tenant->id))->not->toBeNull()
        ->and(ComplianceProfile::withoutTenantScope()->where('tenant_id', $tenant->id)->exists())->toBeFalse();
});
