<?php

namespace App\Modules\Commerce\Http\Controllers\Vendor;

use App\Modules\Commerce\DTOs\Payments\StoreGatewayRow;
use App\Modules\Commerce\Http\Requests\Vendor\StoreGatewayRequest;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Commerce\Services\Payments\StoreGatewaySettingsService;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vendor › Settings › Payment gateways (VEN-078 / 078a, Figma 90:116465): the gateways
 * the platform offers, the selected gateway's editor (own merchant keys masked, sandbox /
 * live, check connection, save), set primary, and the payment readiness checklist.
 * Credentials come only from the database (store_payment_gateways, encrypted).
 *
 * Decision #212 (mandatory "Set up a payment gateway"): the page says whether the store's
 * own keys meet the requirement, shows the webhook URL to paste for own keys, the active
 * mode (warning when a launched store charges with test keys), the platform gateways that
 * cannot run on store keys yet, and — when opened from the setup (?from=onboarding|setup)
 * — the way back once a gateway is connected.
 */
class PaymentGatewayController extends Controller
{
    /**
     * Setup pages that open this page with ?from= and where the way back leads.
     */
    public const RETURN_TO = ['onboarding', 'setup'];

    public const RETURN_SESSION_KEY = 'vendor.payment_gateways_from';

    public function __construct(
        private readonly StoreGatewaySettingsService $gateways,
        private readonly StorefrontGatewayService $storefront,
    ) {}

    public function index(Request $request): View
    {
        $this->rememberReturn($request);
        $list = $this->gateways->list();

        return $this->page($request, $list, $list[0] ?? null);
    }

    public function show(Request $request, string $code): View
    {
        $this->rememberReturn($request);
        $item = $this->gateways->find(PaymentGatewayCode::tryFrom($code) ?? abort(404));

        return $this->page($request, $this->gateways->list(), $item);
    }

    public function update(StoreGatewayRequest $request, string $code): JsonResponse
    {
        $row = $this->gateways->update($request->code(), $request->toData());

        return JsonResponder::success(__('commerce::gateways.saved', ['name' => $row->code->brand()]), redirect: vendor_route('settings.payment-gateways.show', ['code' => $row->code->value]));
    }

    public function test(string $code): JsonResponse
    {
        $gateway = PaymentGatewayCode::tryFrom($code) ?? abort(404);
        $result = $this->gateways->test($gateway);

        return $result->ok
            ? JsonResponder::success(__('commerce::gateways.test_ok', ['name' => $gateway->brand()]), ['ok' => true], vendor_route('settings.payment-gateways.show', ['code' => $code]))
            : JsonResponder::error(__('commerce::gateways.test_failed', ['name' => $gateway->brand(), 'error' => (string) ($result->error?->label() ?? '')]), 422, ['ok' => false]);
    }

    public function primary(string $code): JsonResponse
    {
        $row = $this->gateways->setPrimary(PaymentGatewayCode::tryFrom($code) ?? abort(404));

        return JsonResponder::success(__('commerce::gateways.primary_set', ['name' => $row->code->brand()]), redirect: vendor_route('settings.payment-gateways.show', ['code' => $code]));
    }

    /**
     * @param  list<StoreGatewayRow>  $list
     */
    private function page(Request $request, array $list, ?StoreGatewayRow $current): View
    {
        $tenant = tenant();
        $launched = $tenant instanceof Tenant && ! $tenant->isLaunchPending();
        $own = $this->storefront->ownOptions();
        $from = $request->session()->get(self::RETURN_SESSION_KEY);

        return view('commerce::vendor.gateways.index', [
            'list' => $list,
            'current' => $current,
            'form' => $current !== null ? $this->gateways->credentialForm($current->row) : [],
            'modes' => GatewayMode::options(),
            'readiness' => $this->gateways->readiness(),
            'requirementMet' => $own !== [],
            'launched' => $launched,
            'liveTestKeys' => $launched ? array_values(array_filter($own, static fn ($option): bool => $option->mode === GatewayMode::Test)) : [],
            'webhookUrl' => $current !== null && $tenant instanceof Tenant ? $this->gateways->webhookUrl($current->code, StoreSettingsService::storeUrl($tenant)) : null,
            'unsupported' => $this->storefront->unsupportedOffered(),
            'returnUrl' => match ($from) {
                'onboarding' => vendor_route('onboarding', ['tab' => 'checklist']),
                'setup' => vendor_route('onboarding.setup', ['step' => 'payments']),
                default => null,
            },
        ]);
    }

    /**
     * Opened from the setup checklist / wizard: keep the way back for this session.
     */
    private function rememberReturn(Request $request): void
    {
        $from = $request->query('from');

        if (is_string($from) && in_array($from, self::RETURN_TO, true)) {
            $request->session()->put(self::RETURN_SESSION_KEY, $from);
        }
    }
}
