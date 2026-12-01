<?php

namespace App\Modules\Platform\Services;

use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Commerce\DTOs\Payments\GatewayOption;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Platform\DTOs\SetupProgressData;
use App\Modules\Platform\DTOs\SetupStepData;
use App\Modules\Platform\Enums\SetupStep;
use App\Modules\Platform\Enums\SetupStepState;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\SetupSignalsRepositoryContract;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Routing\VendorPanel;
use App\Shared\Routing\VendorPanelMode;
use App\Shared\Services\BaseService;
use Illuminate\Support\Facades\Route;

/**
 * Vendor onboarding (VEN-007, decision #159): the panel tour and the setup checklist of
 * the current store. Every step is computed from real data, never hard-coded:
 *
 *  - StoreDetails: name + phone (tenant) + description + address (store settings);
 *  - CountriesLanguages: selling countries set and at least one enabled store language;
 *  - Categories: the store's selling categories are not empty;
 *  - ImportProducts: the store sells any product;
 *  - Theme: a theme family is chosen;
 *  - Logo: an uploaded logo;
 *  - PaymentReadiness: a storefront gateway is ready (active row whose connection check
 *    passed: own keys "connected" or the connected central config), else Skipped when
 *    the vendor chose "Skip for now";
 *  - Compliance: the compliance profile has no missing field (ComplianceCenterService);
 *  - Pages: the default pages were reviewed (first page save or "Mark reviewed");
 *  - Domain / Tour (optional): a custom domain / the tour finished;
 *  - Launch: launched from the wizard (stores without the launch-pending flag are live).
 *
 * While the store is still provisioning the store-database steps stay open and the
 * progress says so instead of failing.
 */
class OnboardingService extends BaseService
{
    /**
     * Panel tour stops: key => vendor route (without prefix) the stop points at.
     *
     * @var array<string, string>
     */
    public const TOUR = [
        'dashboard' => 'dashboard',
        'products' => 'catalog.products.index',
        'orders' => 'orders.index',
        'store' => 'store.appearance',
        'finance' => 'finance.subscription',
        'settings' => 'settings.languages.index',
    ];

    public const DESCRIPTION_MAX = 1000;

    public const ADDRESS_MAX = 255;

    public function __construct(
        private readonly StoreSettingsService $settings,
        private readonly StoreSettingRepositoryContract $storeSettings,
        private readonly SetupSignalsRepositoryContract $signals,
        private readonly StoreProductRepositoryContract $storeProducts,
        private readonly SetupWizardService $wizard,
        private readonly StorefrontGatewayService $gateways,
        private readonly ComplianceCenterService $compliance,
    ) {}

    public function progress(Tenant $tenant): SetupProgressData
    {
        return $this->build($tenant);
    }

    /**
     * The step when it still needs the vendor (not Done), for the soft-gate banners on
     * Products (Theme) and Orders (PaymentReadiness).
     */
    public function openStep(Tenant $tenant, SetupStep $step): ?SetupStepData
    {
        $item = $this->build($tenant)->step($step);

        return $item !== null && $item->state !== SetupStepState::Done ? $item : null;
    }

    public static function isProvisioning(Tenant $tenant): bool
    {
        return in_array($tenant->status, [TenantStatus::Pending, TenantStatus::Provisioning, TenantStatus::Failed], true);
    }

    public function tourFinished(): bool
    {
        return $this->settings->timestamp(StoreSettingKey::TourCompletedAt) !== null
            || $this->settings->timestamp(StoreSettingKey::TourDismissedAt) !== null;
    }

    public function completeTour(): void
    {
        $this->settings->stamp(StoreSettingKey::TourCompletedAt);
    }

    public function dismissTour(): void
    {
        $this->settings->stamp(StoreSettingKey::TourDismissedAt);
    }

    public function skipPaymentReadiness(): void
    {
        $this->settings->stamp(StoreSettingKey::PaymentReadinessSkippedAt);
    }

    /**
     * Stamps "default pages reviewed" once (first page save or "Mark reviewed").
     */
    public function markPagesReviewed(): void
    {
        if ($this->settings->timestamp(StoreSettingKey::PagesReviewedAt) === null) {
            $this->settings->stamp(StoreSettingKey::PagesReviewedAt);
        }
    }

    public function pagesReviewed(): bool
    {
        return $this->settings->timestamp(StoreSettingKey::PagesReviewedAt) !== null;
    }

    /**
     * Whether this staff member hid the setup checklist widget of this store.
     */
    public function checklistHidden(int $staffId): bool
    {
        return array_key_exists((string) $staffId, $this->hiddenMap());
    }

    public function hideChecklist(int $staffId): void
    {
        $this->storeSettings->put(StoreSettingKey::SetupChecklistHidden, [...$this->hiddenMap(), (string) $staffId => now()->toIso8601String()]);
    }

    public function showChecklist(int $staffId): void
    {
        $map = $this->hiddenMap();
        unset($map[(string) $staffId]);

        $map === []
            ? $this->storeSettings->forget(StoreSettingKey::SetupChecklistHidden)
            : $this->storeSettings->put(StoreSettingKey::SetupChecklistHidden, $map);
    }

    /**
     * Store details kept in the store settings (Settings › General).
     *
     * @return array{description: string|null, address: string|null}
     */
    public function storeDetails(): array
    {
        return [
            'description' => $this->text(StoreSettingKey::StoreDescription),
            'address' => $this->text(StoreSettingKey::StoreAddress),
        ];
    }

    public function saveStoreDetails(?string $description, ?string $address): void
    {
        foreach ([StoreSettingKey::StoreDescription->value => $description, StoreSettingKey::StoreAddress->value => $address] as $key => $value) {
            $setting = StoreSettingKey::from($key);
            $value !== null && trim($value) !== ''
                ? $this->storeSettings->put($setting, trim($value))
                : $this->storeSettings->forget($setting);
        }
    }

    /**
     * Tour stops with their link when the page exists.
     *
     * @return list<array{key: string, url: ?string}>
     */
    public function tourStops(): array
    {
        $stops = [];

        foreach (self::TOUR as $key => $route) {
            $stops[] = ['key' => $key, 'url' => self::accessibleVendorUrl($route)];
        }

        return $stops;
    }

    private function build(Tenant $tenant): SetupProgressData
    {
        $provisioning = self::isProvisioning($tenant);
        $context = $provisioning ? [] : $this->storeContext($tenant);
        $done = $this->doneMap($tenant, $context, $provisioning);
        $paymentSkipped = ! $provisioning && $this->settings->timestamp(StoreSettingKey::PaymentReadinessSkippedAt) !== null;

        $steps = [];
        $completed = 0;
        $total = 0;
        $nextAssigned = false;

        foreach (SetupStep::cases() as $step) {
            $state = match (true) {
                $done[$step->value] => SetupStepState::Done,
                $step === SetupStep::PaymentReadiness && $paymentSkipped => SetupStepState::Skipped,
                $step->isOptional() => SetupStepState::Optional,
                ! $nextAssigned => SetupStepState::Next,
                default => SetupStepState::Pending,
            };

            $nextAssigned = $nextAssigned || $state === SetupStepState::Next;

            if (! $step->isOptional()) {
                $total++;
                $completed += $state->isComplete() ? 1 : 0;
            }

            $route = $step->route();
            $pageUrl = $route !== null ? self::vendorUrl($route) : null;

            $steps[] = new SetupStepData(
                step: $step,
                state: $state,
                title: (string) __('platform::onboarding.steps.'.$step->value.'.title'),
                detail: $this->detail($step, $tenant, $state, $context, $provisioning),
                url: $pageUrl !== null && self::canOpen($route) ? $pageUrl : null,
            );
        }

        return new SetupProgressData(
            steps: $steps,
            completed: $completed,
            total: $total,
            tourFinished: $done[SetupStep::Tour->value],
            provisioning: $provisioning,
            launched: $done[SetupStep::Launch->value],
        );
    }

    /**
     * Store-database signals, read once per build (the store is provisioned).
     *
     * @return array{languages: list<string>, gateways: list<GatewayOption>, details: array{description: string|null, address: string|null}}
     */
    private function storeContext(Tenant $tenant): array
    {
        return [
            'languages' => $this->signals->enabledLanguageCodes(),
            'gateways' => $this->gateways->options(),
            'details' => $this->storeDetails(),
        ];
    }

    /**
     * @param  array{languages?: list<string>, gateways?: list<GatewayOption>, details?: array{description: string|null, address: string|null}}  $context
     * @return array<string, bool>
     */
    private function doneMap(Tenant $tenant, array $context, bool $provisioning): array
    {
        $store = static fn (callable $check): bool => ! $provisioning && (bool) $check();

        return [
            SetupStep::StoreDetails->value => $this->missingStoreDetails($tenant, $context) === [],
            SetupStep::CountriesLanguages->value => $this->wizard->sellingCountryIds($tenant) !== [] && ($context['languages'] ?? []) !== [],
            SetupStep::Categories->value => array_filter((array) ($tenant->selling_category_ids ?? []), 'is_numeric') !== [],
            SetupStep::ImportProducts->value => $store(fn (): bool => $this->storeProducts->hasAny()),
            SetupStep::Theme->value => $store(fn (): bool => $this->wizard->themeFamily($tenant) !== null),
            SetupStep::Logo->value => $store(fn (): bool => $this->settings->logoPath() !== null),
            SetupStep::PaymentReadiness->value => ($context['gateways'] ?? []) !== [],
            SetupStep::Compliance->value => $this->complianceMissing($tenant) === 0,
            SetupStep::Pages->value => $store(fn (): bool => $this->pagesReviewed()),
            SetupStep::Domain->value => $this->signals->hasCustomDomain($tenant),
            SetupStep::Tour->value => $store(fn (): bool => $this->tourFinished()),
            SetupStep::Launch->value => $store(fn (): bool => ! $tenant->isLaunchPending() || $this->settings->timestamp(StoreSettingKey::LaunchedAt) !== null),
        ];
    }

    /**
     * Store-detail parts still empty (field keys of platform::onboarding.store_fields).
     *
     * @param  array{details?: array{description: string|null, address: string|null}}  $context
     * @return list<string>
     */
    private function missingStoreDetails(Tenant $tenant, array $context): array
    {
        $details = $context['details'] ?? ['description' => null, 'address' => null];
        $missing = [];

        foreach (['name' => $tenant->name, 'phone' => $tenant->owner_phone, 'description' => $details['description'], 'address' => $details['address']] as $field => $value) {
            if (! filled($value)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * Number of compliance fields / documents still required (0 = complete).
     */
    private function complianceMissing(Tenant $tenant): int
    {
        $profile = $this->compliance->profile((int) $tenant->getTenantKey());

        if ($profile === null) {
            return -1;
        }

        return array_sum(array_map('count', $this->compliance->missing($profile)));
    }

    /**
     * @param  array{languages?: list<string>, gateways?: list<GatewayOption>, details?: array{description: string|null, address: string|null}}  $context
     */
    private function detail(SetupStep $step, Tenant $tenant, SetupStepState $state, array $context, bool $provisioning): string
    {
        $key = 'platform::onboarding.steps.'.$step->value.'.detail';

        if ($provisioning && $step->needsStoreDatabase() && $state !== SetupStepState::Done) {
            return (string) __('platform::onboarding.provisioning.step');
        }

        if ($state === SetupStepState::Done) {
            return match ($step) {
                SetupStep::CountriesLanguages => (string) trans_choice('platform::onboarding.steps.countries_languages.summary', count($this->wizard->sellingCountryIds($tenant)), [
                    'count' => count($this->wizard->sellingCountryIds($tenant)),
                    'languages' => implode(', ', $context['languages'] ?? []),
                ]),
                SetupStep::Categories => (string) trans_choice('platform::onboarding.steps.categories.summary', count((array) $tenant->selling_category_ids), ['count' => count((array) $tenant->selling_category_ids)]),
                SetupStep::Theme => (string) $this->wizard->themeLabel($tenant),
                SetupStep::PaymentReadiness => implode(', ', array_map(static fn (GatewayOption $option): string => $option->name, $context['gateways'] ?? [])),
                default => (string) __('platform::onboarding.steps.'.$step->value.'.done'),
            };
        }

        return match ($step) {
            SetupStep::StoreDetails => (string) __('platform::onboarding.steps.store_details.missing', [
                'fields' => implode(__('platform::onboarding.list_separator'), array_map(
                    static fn (string $field): string => (string) __('platform::onboarding.store_fields.'.$field),
                    $this->missingStoreDetails($tenant, $context),
                )),
            ]),
            SetupStep::CountriesLanguages => $this->wizard->sellingCountryIds($tenant) === []
                ? (string) __($key)
                : (string) __('platform::onboarding.steps.countries_languages.no_language'),
            SetupStep::Compliance => ($missing = $this->complianceMissing($tenant)) > 0
                ? (string) trans_choice('platform::onboarding.steps.compliance.missing', $missing, ['count' => $missing])
                : (string) __($key),
            default => (string) __($key),
        };
    }

    /**
     * @return array<string, string>
     */
    private function hiddenMap(): array
    {
        $map = $this->storeSettings->get(StoreSettingKey::SetupChecklistHidden);

        return is_array($map) ? array_filter($map, 'is_string') : [];
    }

    private function text(StoreSettingKey $key): ?string
    {
        $value = $this->storeSettings->get($key);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * URL of a vendor panel page in the current host mode, or null while the route is
     * not registered (the page ships in a later phase).
     */
    public static function vendorUrl(string $route): ?string
    {
        $prefix = VendorPanel::mode() === VendorPanelMode::CentralHost ? VendorPanel::CENTRAL_NAME_PREFIX : VendorPanel::TENANT_NAME_PREFIX;

        return Route::has($prefix.$route) ? vendor_route($route) : null;
    }

    /**
     * Like vendorUrl(), but null when the signed-in member lacks the route's
     * `permission:` middleware (RQA-VEN-007: never show a link that answers 403).
     */
    public static function accessibleVendorUrl(string $route): ?string
    {
        $url = self::vendorUrl($route);

        return $url !== null && self::canOpen($route) ? $url : null;
    }

    /**
     * The vendor member passes every `permission:a|b,vendor` middleware of the route.
     */
    public static function canOpen(string $route): bool
    {
        $prefix = VendorPanel::mode() === VendorPanelMode::CentralHost ? VendorPanel::CENTRAL_NAME_PREFIX : VendorPanel::TENANT_NAME_PREFIX;
        $definition = Route::getRoutes()->getByName($prefix.$route);

        if ($definition === null) {
            return false;
        }

        $user = auth('vendor')->user();

        foreach ($definition->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                continue;
            }

            $permissions = explode('|', explode(',', substr($middleware, strlen('permission:')))[0]);

            if ($user === null || ! $user->canAny($permissions)) {
                return false;
            }
        }

        return true;
    }
}
