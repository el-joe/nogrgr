<?php

use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Modules\Platform\DTOs\SetupProgressData;
use App\Modules\Platform\Enums\ComplianceAccountType;
use App\Modules\Platform\Enums\ComplianceDocumentType;
use App\Modules\Platform\Enums\DomainType;
use App\Modules\Platform\Enums\SetupStep;
use App\Modules\Platform\Enums\SetupStepState;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\ComplianceDocument;
use App\Modules\Platform\Models\ComplianceProfile;
use App\Modules\Platform\Models\StoreSetting;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\ComplianceCenterService;
use App\Modules\Platform\Services\OnboardingService;
use Illuminate\Support\Str;

/*
| B-SETUP (decision #159): every setup checklist step is computed from real data. One
| block per step: not done on a bare store, done once its data exists.
*/

function setupProgress(Tenant $tenant): SetupProgressData
{
    return $tenant->run(fn (): SetupProgressData => app(OnboardingService::class)->progress($tenant->fresh()));
}

function setupState(Tenant $tenant, SetupStep $step): SetupStepState
{
    $item = setupProgress($tenant)->step($step);
    expect($item)->not->toBeNull();

    return $item->state;
}

function setupDetail(Tenant $tenant, SetupStep $step): string
{
    return (string) setupProgress($tenant)->step($step)?->detail;
}

function putSetupSetting(Tenant $tenant, StoreSettingKey $key, mixed $value): void
{
    $tenant->run(fn () => StoreSetting::query()->updateOrCreate(['key' => $key->value], ['value' => $value]));
}

function completeComplianceProfile(Tenant $tenant, ComplianceAccountType $type = ComplianceAccountType::Individual): ComplianceProfile
{
    $profile = ComplianceProfile::factory()->create([
        'tenant_id' => $tenant->id,
        'account_type' => $type,
        'owner_name' => 'Mostafa Gamal',
        'owner_id_number' => '1023456789',
        'owner_phone' => '+966550102030',
        'country_id' => Country::factory()->create()->id,
        'address' => 'King Fahd Road, Riyadh',
        'company_email' => 'kyc@store.test',
        'bank_name' => 'Al Rajhi Bank',
        'iban' => 'SA0380000000608010167519',
        'account_name' => 'Megz Trading',
        'legal_name' => $type === ComplianceAccountType::Company ? 'Megz Trading Est.' : null,
        'registration_number' => $type === ComplianceAccountType::Company ? '1010998221' : null,
        'terms_version' => app(ComplianceCenterService::class)->termsVersion(),
        'terms_accepted_at' => now(),
    ]);
    ComplianceDocument::factory()->create(['tenant_id' => $tenant->id, 'compliance_profile_id' => $profile->id, 'type' => ComplianceDocumentType::NationalId]);

    return $profile;
}

function setupStore(array $attributes = []): Tenant
{
    return test()->createTenant('setup-'.Str::lower(Str::random(8)), $attributes);
}

it('lists the 12 steps in order and counts only the non-optional ones', function (): void {
    $progress = setupProgress(setupStore());

    expect(array_map(fn ($item) => $item->step, $progress->steps))->toBe(SetupStep::cases())
        ->and($progress->total)->toBe(10)
        ->and(SetupStep::Domain->isOptional())->toBeTrue()
        ->and(SetupStep::Tour->isOptional())->toBeTrue()
        ->and(SetupStep::PaymentReadiness->isSkippable())->toBeTrue();
});

it('marks the first open required step as Next and the optional ones as Optional', function (): void {
    $tenant = setupStore(['owner_phone' => null]);

    expect(setupState($tenant, SetupStep::StoreDetails))->toBe(SetupStepState::Next)
        ->and(setupState($tenant, SetupStep::Categories))->toBe(SetupStepState::Pending)
        ->and(setupState($tenant, SetupStep::Domain))->toBe(SetupStepState::Optional)
        ->and(setupState($tenant, SetupStep::Tour))->toBe(SetupStepState::Optional);
});

describe('store details', function (): void {
    it('needs name, phone, description and address', function (): void {
        $tenant = setupStore(['owner_phone' => '+966500000000']);

        expect(setupState($tenant, SetupStep::StoreDetails))->not->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::StoreDetails))->toContain(__('platform::onboarding.store_fields.description'))
            ->toContain(__('platform::onboarding.store_fields.address'));

        putSetupSetting($tenant, StoreSettingKey::StoreDescription, 'Kids clothes and toys');
        expect(setupState($tenant, SetupStep::StoreDetails))->not->toBe(SetupStepState::Done);

        putSetupSetting($tenant, StoreSettingKey::StoreAddress, 'King Fahd Road, Riyadh');
        expect(setupState($tenant, SetupStep::StoreDetails))->toBe(SetupStepState::Done);
    });

    it('is not done without a phone', function (): void {
        $tenant = setupStore(['owner_phone' => null]);
        putSetupSetting($tenant, StoreSettingKey::StoreDescription, 'Kids clothes');
        putSetupSetting($tenant, StoreSettingKey::StoreAddress, 'Riyadh');

        expect(setupState($tenant, SetupStep::StoreDetails))->not->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::StoreDetails))->toContain(__('platform::onboarding.store_fields.phone'));
    });
});

describe('countries and languages', function (): void {
    it('needs selling countries', function (): void {
        $tenant = setupStore();
        $tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());

        expect(setupState($tenant, SetupStep::CountriesLanguages))->not->toBe(SetupStepState::Done);

        $tenant->update(['selling_country_ids' => [Country::factory()->create()->id]]);
        expect(setupState($tenant, SetupStep::CountriesLanguages))->toBe(SetupStepState::Done);
    });

    it('needs at least one enabled store language', function (): void {
        $tenant = setupStore(['selling_country_ids' => [Country::factory()->create()->id]]);

        expect(setupState($tenant, SetupStep::CountriesLanguages))->not->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::CountriesLanguages))->toBe(__('platform::onboarding.steps.countries_languages.no_language'));

        $tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
        expect(setupState($tenant, SetupStep::CountriesLanguages))->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::CountriesLanguages))->toContain('ar')->toContain('en');

        $tenant->run(fn () => TenantLanguage::query()->update(['is_enabled' => false]));
        expect(setupState($tenant, SetupStep::CountriesLanguages))->not->toBe(SetupStepState::Done);
    });
});

it('completes categories once the store has selling categories', function (): void {
    $tenant = setupStore(['selling_category_ids' => []]);
    expect(setupState($tenant, SetupStep::Categories))->not->toBe(SetupStepState::Done);

    $tenant->update(['selling_category_ids' => [11, 12]]);
    expect(setupState($tenant, SetupStep::Categories))->toBe(SetupStepState::Done)
        ->and(setupDetail($tenant, SetupStep::Categories))->toBe(trans_choice('platform::onboarding.steps.categories.summary', 2, ['count' => 2]));
});

it('completes import products once the store sells a product', function (): void {
    $tenant = setupStore();
    expect(setupState($tenant, SetupStep::ImportProducts))->not->toBe(SetupStepState::Done);

    $tenant->run(fn () => StoreProduct::factory()->create(['source' => StoreProductSource::Own]));
    expect(setupState($tenant, SetupStep::ImportProducts))->toBe(SetupStepState::Done);
});

it('completes the theme once a theme family is chosen', function (): void {
    $tenant = setupStore();
    expect(setupState($tenant, SetupStep::Theme))->not->toBe(SetupStepState::Done);

    $tenant->forceFill(['theme_family' => 'souqify'])->save();
    expect(setupState($tenant, SetupStep::Theme))->toBe(SetupStepState::Done);
});

it('completes the logo once a logo is uploaded', function (): void {
    $tenant = setupStore();
    expect(setupState($tenant, SetupStep::Logo))->not->toBe(SetupStepState::Done);

    putSetupSetting($tenant, StoreSettingKey::LogoPath, 'branding/logo.png');
    expect(setupState($tenant, SetupStep::Logo))->toBe(SetupStepState::Done);
});

it('completes pages once the default pages are reviewed', function (): void {
    $tenant = setupStore();
    expect(setupState($tenant, SetupStep::Pages))->not->toBe(SetupStepState::Done);

    $tenant->run(fn () => app(OnboardingService::class)->markPagesReviewed());
    expect(setupState($tenant, SetupStep::Pages))->toBe(SetupStepState::Done);
});

it('keeps the first pages-reviewed stamp', function (): void {
    $tenant = setupStore();
    putSetupSetting($tenant, StoreSettingKey::PagesReviewedAt, '2026-11-01T10:00:00+00:00');

    $tenant->run(fn () => app(OnboardingService::class)->markPagesReviewed());

    expect($tenant->run(fn () => StoreSetting::query()->where('key', StoreSettingKey::PagesReviewedAt->value)->value('value')))->toBe('2026-11-01T10:00:00+00:00');
});

it('shows a connected custom domain as done without counting it', function (): void {
    $tenant = setupStore();
    $before = setupProgress($tenant)->completed;
    $tenant->domains()->create(['domain' => 'shop-'.Str::lower(Str::random(6)).'.test', 'type' => DomainType::Custom, 'is_primary' => false]);

    expect(setupState($tenant, SetupStep::Domain))->toBe(SetupStepState::Done)
        ->and(setupProgress($tenant)->completed)->toBe($before);
});

it('shows the finished tour as done without counting it', function (): void {
    $tenant = setupStore();
    $tenant->run(fn () => app(OnboardingService::class)->dismissTour());

    expect(setupState($tenant, SetupStep::Tour))->toBe(SetupStepState::Done)
        ->and(setupProgress($tenant)->tourFinished)->toBeTrue();
});

describe('launch', function (): void {
    it('is open while the registered store is launch-pending', function (): void {
        $tenant = setupStore([Tenant::LAUNCH_PENDING => true]);

        expect(setupState($tenant, SetupStep::Launch))->not->toBe(SetupStepState::Done)
            ->and(setupProgress($tenant)->launched)->toBeFalse();
    });

    it('is done once the flag is cleared or the launch is stamped', function (): void {
        $tenant = setupStore([Tenant::LAUNCH_PENDING => true]);
        putSetupSetting($tenant, StoreSettingKey::LaunchedAt, now()->toIso8601String());
        expect(setupState($tenant, SetupStep::Launch))->toBe(SetupStepState::Done);

        $live = setupStore();
        expect(setupState($live, SetupStep::Launch))->toBe(SetupStepState::Done);
    });
});

describe('compliance', function (): void {
    it('is open without a compliance profile', function (): void {
        $tenant = setupStore();

        expect(setupState($tenant, SetupStep::Compliance))->not->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::Compliance))->toBe(__('platform::onboarding.steps.compliance.detail'));
    });

    it('counts the missing required items of a draft profile', function (): void {
        $tenant = setupStore();
        ComplianceProfile::factory()->create(['tenant_id' => $tenant->id, 'account_type' => ComplianceAccountType::Individual, 'owner_name' => null, 'iban' => null]);

        $service = app(ComplianceCenterService::class);
        $missing = $tenant->run(fn (): int => array_sum(array_map('count', $service->missing($service->profile($tenant->id)))));

        expect($missing)->toBeGreaterThanOrEqual(2)
            ->and(setupState($tenant, SetupStep::Compliance))->not->toBe(SetupStepState::Done)
            ->and(setupDetail($tenant, SetupStep::Compliance))->toBe(trans_choice('platform::onboarding.steps.compliance.missing', $missing, ['count' => $missing]));
    });

    it('is done for a complete individual profile', function (): void {
        $tenant = setupStore();
        completeComplianceProfile($tenant);

        expect(setupState($tenant, SetupStep::Compliance))->toBe(SetupStepState::Done);
    });

    it('needs the registration number and document for a company', function (): void {
        $tenant = setupStore();
        $profile = completeComplianceProfile($tenant, ComplianceAccountType::Company);

        expect(setupState($tenant, SetupStep::Compliance))->not->toBe(SetupStepState::Done);

        ComplianceDocument::factory()->create(['tenant_id' => $tenant->id, 'compliance_profile_id' => $profile->id, 'type' => ComplianceDocumentType::CommercialRegistration]);
        expect(setupState($tenant, SetupStep::Compliance))->toBe(SetupStepState::Done);
    });

    it('is open again when the terms were accepted for an older version', function (): void {
        $tenant = setupStore();
        completeComplianceProfile($tenant)->update(['terms_version' => 'old-version']);

        expect(setupState($tenant, SetupStep::Compliance))->not->toBe(SetupStepState::Done);
    });
});

describe('provisioning store', function (): void {
    it('renders from central data and flags the provisioning state', function (): void {
        $tenant = setupStore(['status' => TenantStatus::Provisioning, 'selling_category_ids' => [5]]);
        $progress = setupProgress($tenant);

        expect($progress->provisioning)->toBeTrue()
            ->and($progress->isComplete())->toBeFalse()
            ->and($progress->step(SetupStep::Categories)?->state)->toBe(SetupStepState::Done)
            ->and($progress->step(SetupStep::Theme)?->detail)->toBe(__('platform::onboarding.provisioning.step'))
            ->and($progress->step(SetupStep::Launch)?->state)->not->toBe(SetupStepState::Done);
    });
});

it('computes the progress percent over the counted steps', function (): void {
    $tenant = setupStore(['selling_category_ids' => [3], 'theme_family' => 'souqify']);
    $progress = setupProgress($tenant);

    // Categories + Theme + Launch (a store without the launch-pending flag is live) = 3 of 10.
    expect($progress->completed)->toBe(3)
        ->and($progress->total)->toBe(10)
        ->and($progress->percent())->toBe(30)
        ->and($progress->remaining())->toBe(7);
});
