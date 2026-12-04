<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Shared\Http\Controller;
use App\Shared\Http\JsonResponder;
use App\Shared\Navigation\PanelBadges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Current sidebar badge counts of the signed-in panel user (live refresh of the sidebar,
 * resources/js/panels/ui/sidebar-badges.js): {data: {counts: {badgeKey: n}}}. One action
 * per panel guard; every counter checks the user's own permissions.
 */
class PanelBadgeController extends Controller
{
    public function __construct(private readonly PanelBadges $badges) {}

    public function admin(Request $request): JsonResponse
    {
        return $this->respond('admin', $request);
    }

    public function vendor(Request $request): JsonResponse
    {
        return $this->respond('vendor', $request);
    }

    public function owner(Request $request): JsonResponse
    {
        return $this->respond('owner', $request);
    }

    private function respond(string $surface, Request $request): JsonResponse
    {
        return JsonResponder::success(data: ['counts' => (object) $this->badges->for($surface, $request->user($surface))], headers: ['Cache-Control' => 'no-store, private']);
    }
}
