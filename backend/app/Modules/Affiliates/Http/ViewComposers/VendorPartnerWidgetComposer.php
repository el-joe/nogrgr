<?php

namespace App\Modules\Affiliates\Http\ViewComposers;

use App\Modules\Affiliates\Services\AffiliateAccountService;
use App\Modules\Affiliates\Services\AffiliatePortalService;
use App\Modules\Affiliates\Services\PayoutRequestService;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Data of the vendor dashboard partner card (VEN-009b, view affiliates::vendor._partner,
 * Figma 12:11267 section 10): link, commission, requestable reward, link visits (30 days
 * + change), registered traders (all time) and those active in 30 days; null unless the
 * signed-in staff member may see the partner program.
 */
final class VendorPartnerWidgetComposer
{
    public function __construct(
        private readonly AffiliateAccountService $accounts,
        private readonly AffiliatePortalService $portal,
        private readonly PayoutRequestService $requests,
    ) {}

    public function compose(View $view): void
    {
        $staff = Auth::guard('vendor')->user();
        $tenant = tenant();

        if ($staff === null || ! $tenant instanceof Tenant || ! $staff->can('partner.view')) {
            $view->with('partner', null);

            return;
        }

        $affiliate = $this->accounts->createForTenant($tenant);
        $overview = $this->portal->overview($affiliate);

        $view->with('partner', [
            'link' => $this->portal->referralLink($affiliate),
            'commission' => $this->accounts->commissionLabel($affiliate),
            'balance' => $this->requests->requestable($affiliate)->format(),
            'url' => vendor_route('partner.index'),
            'visits' => $overview['clicks'],
            'visits_delta' => $overview['clicksDelta'],
            'traders' => $overview['conversionsTotal'],
            'active_traders' => $overview['conversions'],
            'can_withdraw' => $overview['canRequest'],
        ]);
    }
}
