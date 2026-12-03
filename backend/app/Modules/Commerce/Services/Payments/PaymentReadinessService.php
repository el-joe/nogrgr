<?php

namespace App\Modules\Commerce\Services\Payments;

use App\Modules\Commerce\DTOs\Payments\PaymentReadinessReport;
use App\Modules\Commerce\DTOs\Payments\ReadinessCheck;
use App\Modules\Commerce\DTOs\Payments\StoreGatewayRow;
use App\Modules\Commerce\Enums\GatewayConnection;
use App\Modules\Commerce\Enums\ReadinessState;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Platform\Enums\ComplianceSection;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Services\ComplianceCenterService;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Vendor › Settings › Payment readiness (old "Payment readiness" page, decision #183):
 * can this store take online payments and be paid out? Every check is computed from the
 * same data the checkout and the setup checklist use (StoreGatewaySettingsService rows,
 * the compliance profile), and links to the page that fixes it.
 *
 *  gateways  a gateway is listed at checkout · own merchant keys passed their connection
 *            check · a primary gateway is chosen · a gateway runs in live mode · cards are
 *            accepted · wallets (Apple Pay / Google Pay) — optional
 *  payouts   compliance (KYC) profile complete · bank details complete · review status
 */
class PaymentReadinessService
{
    public const WALLET_METHODS = ['apple_pay', 'google_pay', 'wallets'];

    public function __construct(
        private readonly StoreGatewaySettingsService $gateways,
        private readonly ComplianceCenterService $compliance,
    ) {}

    /**
     * @param  Authorizable|null  $viewer  links are only given for pages the viewer may open
     */
    public function report(int $tenantId, ?Authorizable $viewer = null): PaymentReadinessReport
    {
        $list = $this->gateways->list();

        return new PaymentReadinessReport(
            groups: [
                'gateways' => $this->gatewayChecks($list),
                'payouts' => $this->payoutChecks($tenantId, (bool) $viewer?->can('settings.compliance.view')),
            ],
            offered: $list !== [],
        );
    }

    /**
     * @param  list<StoreGatewayRow>  $list
     * @return list<ReadinessCheck>
     */
    private function gatewayChecks(array $list): array
    {
        $index = vendor_route('settings.payment-gateways.index');
        $show = static fn (StoreGatewayRow $item): string => vendor_route('settings.payment-gateways.show', ['code' => $item->code->value]);
        $names = static fn (array $items): string => implode(__('commerce::readiness.separator'), array_map(static fn (StoreGatewayRow $item): string => $item->code->brand(), $items));

        $ready = array_values(array_filter($list, static fn (StoreGatewayRow $item): bool => $item->ready));
        $own = array_values(array_filter($list, static fn (StoreGatewayRow $item): bool => $item->row->exists && $item->row->use_own && $item->row->is_active));
        $failing = array_values(array_filter($own, static fn (StoreGatewayRow $item): bool => $item->row->connection_status !== GatewayConnection::Connected));
        $primary = array_values(array_filter($ready, static fn (StoreGatewayRow $item): bool => (bool) $item->row->is_primary));
        $live = array_values(array_filter($ready, static fn (StoreGatewayRow $item): bool => $item->row->mode === GatewayMode::Live));
        $methods = array_values(array_unique(array_merge([], ...array_map(static fn (StoreGatewayRow $item): array => StorefrontGatewayService::PAYMENT_METHODS[$item->code->value] ?? [], $ready))));
        $fix = __('commerce::readiness.actions.gateways');

        return [
            new ReadinessCheck(
                'gateway_ready',
                $ready !== [] ? ReadinessState::Ok : ReadinessState::Attention,
                $ready !== [] ? __('commerce::readiness.details.gateway_ready_ok', ['gateways' => $names($ready)]) : __('commerce::readiness.details.gateway_ready_missing'),
                $index,
                $fix,
            ),
            new ReadinessCheck(
                'connection_checked',
                // Decision #212: the platform account no longer satisfies the requirement.
                $failing === [] && $own !== [] ? ReadinessState::Ok : ReadinessState::Attention,
                match (true) {
                    $failing !== [] => __('commerce::readiness.details.connection_failed', ['gateways' => $names($failing)]),
                    $own === [] => __('commerce::readiness.details.connection_platform'),
                    default => __('commerce::readiness.details.connection_ok', ['gateways' => $names($own)]),
                },
                $failing !== [] ? $show($failing[0]) : $index,
                __('commerce::readiness.actions.check'),
            ),
            new ReadinessCheck(
                'primary_set',
                $primary !== [] ? ReadinessState::Ok : ReadinessState::Attention,
                $primary !== [] ? __('commerce::readiness.details.primary_ok', ['gateway' => $names($primary)]) : __('commerce::readiness.details.primary_missing'),
                $ready !== [] ? $show($ready[0]) : $index,
                __('commerce::readiness.actions.primary'),
            ),
            new ReadinessCheck(
                'live_mode',
                $live !== [] ? ReadinessState::Ok : ReadinessState::Attention,
                match (true) {
                    $live !== [] => __('commerce::readiness.details.live_ok', ['gateways' => $names($live)]),
                    $ready !== [] => __('commerce::readiness.details.live_sandbox', ['gateways' => $names($ready)]),
                    default => __('commerce::readiness.details.live_none'),
                },
                $ready !== [] ? $show($ready[0]) : $index,
                __('commerce::readiness.actions.mode'),
            ),
            new ReadinessCheck(
                'cards',
                in_array('card', $methods, true) ? ReadinessState::Ok : ReadinessState::Attention,
                in_array('card', $methods, true) ? __('commerce::readiness.details.cards_ok') : __('commerce::readiness.details.cards_missing'),
                $index,
                $fix,
            ),
            new ReadinessCheck(
                'wallets',
                array_intersect(self::WALLET_METHODS, $methods) !== [] ? ReadinessState::Ok : ReadinessState::Optional,
                array_intersect(self::WALLET_METHODS, $methods) !== [] ? __('commerce::readiness.details.wallets_ok') : __('commerce::readiness.details.wallets_missing'),
                $index,
                $fix,
                optional: true,
            ),
        ];
    }

    /**
     * @return list<ReadinessCheck>
     */
    private function payoutChecks(int $tenantId, bool $canOpen): array
    {
        $profile = $this->compliance->profile($tenantId);
        $missing = $this->compliance->missing($profile);
        $bank = count($missing[ComplianceSection::Bank->value] ?? []);
        $profileSections = array_diff_key($missing, [ComplianceSection::Bank->value => true]);
        $other = array_sum(array_map('count', $profileSections));
        $firstOpen = array_key_first($profileSections);
        $status = $profile->status ?? ComplianceStatus::Draft;
        $url = static fn (?string $step): ?string => $canOpen ? vendor_route('settings.compliance.edit', $step !== null ? ['step' => $step] : []) : null;
        $complete = $bank === 0 && $other === 0;

        return [
            new ReadinessCheck(
                'compliance_profile',
                $other === 0 ? ReadinessState::Ok : ReadinessState::Attention,
                $other === 0 ? __('commerce::readiness.details.compliance_ok') : trans_choice('commerce::readiness.details.compliance_missing', $other, ['count' => $other]),
                $url(is_string($firstOpen) ? $firstOpen : null),
                __('commerce::readiness.actions.compliance'),
            ),
            new ReadinessCheck(
                'bank_details',
                $bank === 0 ? ReadinessState::Ok : ReadinessState::Attention,
                $bank === 0 ? __('commerce::readiness.details.bank_ok') : trans_choice('commerce::readiness.details.bank_missing', $bank, ['count' => $bank]),
                $url(ComplianceSection::Bank->value),
                __('commerce::readiness.actions.bank'),
            ),
            new ReadinessCheck(
                'compliance_review',
                $status === ComplianceStatus::Verified ? ReadinessState::Ok : ReadinessState::Attention,
                match (true) {
                    $status === ComplianceStatus::Verified => __('commerce::readiness.details.review_verified'),
                    $status === ComplianceStatus::NeedsReview => __('commerce::readiness.details.review_pending'),
                    $status === ComplianceStatus::Draft && ! $complete => __('commerce::readiness.details.review_incomplete'),
                    $status === ComplianceStatus::Draft => __('commerce::readiness.details.review_not_submitted'),
                    default => __('commerce::readiness.details.review_action', ['status' => $status->label()]),
                },
                $url($status->isEditableByVendor() ? ComplianceSection::Terms->value : null),
                __('commerce::readiness.actions.review'),
            ),
        ];
    }
}
