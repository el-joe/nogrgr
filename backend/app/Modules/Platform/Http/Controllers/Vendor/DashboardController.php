<?php

namespace App\Modules\Platform\Http\Controllers\Vendor;

use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Platform\Enums\DashboardWidget;
use App\Modules\Platform\Http\Requests\Vendor\DashboardWidgetRequest;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\Dashboard\VendorDashboardWidgetService;
use App\Modules\Platform\Services\OnboardingService;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Reporting\Enums\DashboardPeriod;
use App\Modules\Reporting\Models\OrderFact;
use App\Modules\Reporting\Services\VendorDashboardPerformanceService;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Vendor panel home (VEN-009): welcome header, store status hero ("Store power" = setup
 * progress), setup progress widget (VEN-008), and the permission-aware widgets — pay the
 * platform alert (009a), opportunities + flash-sale modal (009c), new-in central products
 * (009d), live store preview by country (009f) — plus the partner banner (009b) and
 * "Your store's performance" (KPIs + period selector + gross vs collected + status mix +
 * latest orders, client frame 12:11267) for members with analytics.view; the latest
 * orders link to the order page only with orders.view.
 *
 * show() view data:
 *   $tenant, $staff, $storeUrl
 *   $progress, $showChecklist        SetupProgressData (store power ring, "Complete your store now" CTA while < 100 %)
 *   $health                          StoreHealthData: storePower, activeProducts, totalProducts, lowStock,
 *                                    domainReady, paymentReady, profit (period, analytics.view), chip links
 *   $performance                     VendorPerformanceData|null (analytics.view): kpis (orders, average,
 *                                    outstanding, customers), grossChart, statusMix, placedTotal, latestOrders,
 *                                    topCustomers (6), topProducts (6), profit {catalog, own, total}
 *   $periods                         list<DashboardPeriod>
 *   $widgets                         VendorDashboardWidgetsData: owed, opportunities (+ insight per card),
 *                                    offers, newIn, storefront, failed, can
 *   $productRequests                 ProductRequestsSummaryData|null ("Order a product" chips)
 *   $widgetUrls                      DashboardWidget value => JSON endpoint (each widget reloads on its own)
 * The partner banner and AI ads widget get their data from their own view composers.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly OnboardingService $onboarding,
        private readonly VendorDashboardWidgetService $widgets,
        private readonly VendorDashboardPerformanceService $performance,
    ) {}

    public function home(): RedirectResponse
    {
        return redirect()->to(vendor_route('dashboard'));
    }

    /**
     * First visit of a registered, not yet launched store lands on the setup wizard
     * (decision #159 / #160); once per session, so the dashboard stays reachable.
     */
    public function show(Request $request): View|RedirectResponse
    {
        $tenant = tenant();
        abort_unless($tenant instanceof Tenant, 404);

        /** @var VendorStaff $staff */
        $staff = $request->user('vendor');
        $wizardSeen = 'vendor.setup_wizard_seen.'.$tenant->getTenantKey();

        if ($tenant->isLaunchPending() && $staff->can('onboarding.manage') && ! $request->session()->has($wizardSeen)) {
            $request->session()->put($wizardSeen, true);

            return redirect()->to(vendor_route('onboarding.setup'));
        }
        $country = $request->query('country');
        $countryId = filter_var($country, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $canOpenOrders = $staff->can('orders.view');
        $performance = $staff->can('analytics.view')
            ? $this->performance->summary(
                (int) $tenant->getTenantKey(),
                DashboardPeriod::fromQuery($request->query('period')),
                $countryId,
                $canOpenOrders ? static fn (OrderFact $fact): string => vendor_route('sales.orders.show', ['order' => $fact->order_uuid]) : null,
            )
            : null;

        $progress = $this->onboarding->progress($tenant);
        $widgetUrls = [];

        foreach (DashboardWidget::cases() as $widget) {
            if ($widget->permission() === null || $staff->can($widget->permission())) {
                $widgetUrls[$widget->value] = vendor_route('dashboard.widget', ['widget' => $widget->value]);
            }
        }

        return view('platform::vendor.dashboard', [
            'health' => $this->widgets->health($staff, $progress, $performance?->profit['total'] ?? null),
            'productRequests' => $this->widgets->productRequests($staff),
            'widgetUrls' => $widgetUrls,
            'tenant' => $tenant,
            'staff' => $staff,
            'widgets' => $this->widgets->widgets($tenant, $staff, is_string($country) ? $country : null),
            'progress' => $progress,
            // The widget hides itself at 100 % or when this member hid it (decision #159).
            'showChecklist' => ! $progress->isComplete() && ($progress->provisioning || ! $this->onboarding->checklistHidden($staff->id)),
            'storeUrl' => StoreSettingsService::storeUrl($tenant),
            'performance' => $performance,
            'periods' => DashboardPeriod::cases(),
        ]);
    }

    /**
     * One widget's data as JSON (skeleton → data, or the error state on failure / 403).
     */
    public function widget(DashboardWidgetRequest $request, string $widget): JsonResponse
    {
        $tenant = tenant();
        $resolved = DashboardWidget::tryFrom($widget);
        abort_unless($tenant instanceof Tenant && $resolved !== null, 404);

        /** @var VendorStaff $staff */
        $staff = $request->user('vendor');
        abort_if($resolved->permission() !== null && ! $staff->can($resolved->permission()), 403);

        $data = match ($resolved) {
            DashboardWidget::Health => $this->widgets->health(
                $staff,
                $this->onboarding->progress($tenant),
                $staff->can('analytics.view') ? $this->performance->summary((int) $tenant->getTenantKey(), $request->period())->profit['total'] : null,
            )->toArray(),
            DashboardWidget::Performance => $this->performanceData($tenant, $staff, $request),
            DashboardWidget::Owed => $this->widgets->owed($tenant)->toArray(),
            DashboardWidget::Opportunities => array_map(static fn (array $row): array => [
                'id' => $row['product']->id,
                'name' => (string) $row['product']->name,
                'image' => $row['product']->primaryImageUrl('card'),
                'insight' => $row['insight']->toArray(),
            ], $this->widgets->opportunities()),
            DashboardWidget::NewIn => array_map(static fn (Product $product): array => [
                'id' => $product->id,
                'name' => (string) $product->name,
                'image' => $product->primaryImageUrl('card'),
                'cost' => $product->costBasis()->format(),
            ], $this->widgets->newIn()),
            DashboardWidget::Storefront => $this->widgets->storefront($tenant, $staff, $request->country())->toArray(),
            DashboardWidget::Requests => $this->widgets->productRequests($staff)?->toArray(),
        };

        return JsonResponder::success(data: ['widget' => $resolved->value, 'data' => $data]);
    }

    /**
     * @return array<string, mixed>
     */
    private function performanceData(Tenant $tenant, VendorStaff $staff, DashboardWidgetRequest $request): array
    {
        $summary = $this->performance->summary(
            (int) $tenant->getTenantKey(),
            $request->period(),
            $request->countryId(),
            $staff->can('orders.view') ? static fn (OrderFact $fact): string => vendor_route('sales.orders.show', ['order' => $fact->order_uuid]) : null,
        );

        return [
            'period' => $summary->period->value,
            'period_label' => $summary->periodLabel,
            'kpis' => $summary->kpis,
            'gross_chart' => $summary->grossChart,
            'status_mix' => $summary->statusMix,
            'placed_total' => $summary->placedTotal,
            'latest_orders' => $summary->latestOrders,
            'top_customers' => $summary->topCustomers,
            'top_products' => $summary->topProducts,
            'profit' => $summary->profit,
            'display_currency' => $summary->displayCurrency,
        ];
    }
}
