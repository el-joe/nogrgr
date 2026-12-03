<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Steps of the vendor setup checklist (VEN-007b, decision #159: old Account Setup
 * Progress parity), in display order. Optional steps are listed but not counted in the
 * progress. PaymentReadiness ("Set up a payment gateway") is mandatory and cannot be
 * skipped (decision #212).
 */
enum SetupStep: string
{
    use HasEnumHelpers;

    case StoreDetails = 'store_details';
    case CountriesLanguages = 'countries_languages';
    case Categories = 'categories';
    case ImportProducts = 'import_products';
    case Theme = 'theme';
    case Logo = 'logo';
    case PaymentReadiness = 'payment_readiness';
    case Compliance = 'compliance';
    case Pages = 'pages';
    case Domain = 'domain';
    case Tour = 'tour';
    case Launch = 'launch';

    /**
     * Listed, never counted in the progress (a connected domain / finished tour still shows Done).
     */
    public function isOptional(): bool
    {
        return $this === self::Domain || $this === self::Tour;
    }

    /**
     * Needs the store (tenant) database: unknown while the store is still provisioning.
     */
    public function needsStoreDatabase(): bool
    {
        return ! in_array($this, [self::Categories, self::Compliance], true);
    }

    public function icon(): string
    {
        return match ($this) {
            self::StoreDetails => 'store',
            self::CountriesLanguages => 'globe',
            self::Categories => 'layers',
            self::ImportProducts => 'box',
            self::Theme => 'palette',
            self::Logo => 'upload',
            self::PaymentReadiness => 'credit-card',
            self::Compliance => 'shield',
            self::Pages => 'file',
            self::Domain => 'link',
            self::Tour => 'sparkles',
            self::Launch => 'zap',
        };
    }

    /**
     * Query of the step's page: the payment gateways page knows it was opened from the
     * setup checklist and offers the way back (old `?from=onboarding`, decision #212).
     *
     * @return array<string, string>
     */
    public function routeParameters(): array
    {
        return $this === self::PaymentReadiness ? ['from' => 'onboarding'] : [];
    }

    /**
     * Vendor panel route (without prefix) of the page that completes this step; null
     * when the step is completed in place (logo modal, tour tab).
     */
    public function route(): ?string
    {
        return match ($this) {
            self::StoreDetails, self::Categories => 'settings.general',
            self::CountriesLanguages, self::Launch => 'onboarding.setup',
            self::ImportProducts => 'catalog.products.new',
            self::Theme => 'store.themes.index',
            self::PaymentReadiness => 'settings.payment-gateways.index',
            self::Compliance => 'settings.compliance.edit',
            self::Pages => 'store.pages.index',
            self::Domain => 'settings.domains.index',
            self::Logo, self::Tour => null,
        };
    }
}
