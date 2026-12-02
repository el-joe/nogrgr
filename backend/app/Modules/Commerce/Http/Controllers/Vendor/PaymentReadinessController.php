<?php

namespace App\Modules\Commerce\Http\Controllers\Vendor;

use App\Modules\Commerce\Services\Payments\PaymentReadinessService;
use App\Shared\Http\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Vendor › Settings › Payment readiness (VEN-078b, decision #183): read-only report of
 * what the store still needs to take online payments and be paid out.
 */
class PaymentReadinessController extends Controller
{
    public function __construct(private readonly PaymentReadinessService $readiness) {}

    public function index(Request $request): View
    {
        return view('commerce::vendor.gateways.readiness', [
            'report' => $this->readiness->report((int) tenant()?->getTenantKey(), $request->user('vendor')),
        ]);
    }
}
