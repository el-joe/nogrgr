<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\StoreSettingsService;

/**
 * Origin that store uploads (`/tenancy/assets/…`) are served from for the current request
 * (decision #192): the host the shopper asked — sub-domain or custom domain, with its port
 * and scheme — so cached, host-independent URLs come back on the page's own host. A request
 * that named its store with the X-Tenant header on a central host (mobile app) has no store
 * host, so it gets the store's sub-domain origin (StoreSettingsService::assetOrigin()).
 */
final class StoreAssetOrigin
{
    public static function current(): string
    {
        $tenant = tenancy()->initialized ? tenant() : null;

        return $tenant instanceof Tenant ? StoreSettingsService::assetOrigin($tenant) : request()->getSchemeAndHttpHost();
    }
}
