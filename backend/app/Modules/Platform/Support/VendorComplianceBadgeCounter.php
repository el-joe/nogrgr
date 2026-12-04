<?php

namespace App\Modules\Platform\Support;

use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Repositories\Contracts\ComplianceProfileRepositoryContract;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Vendor sidebar "settings.compliance": 1 while the platform sent the compliance profile
 * back (needs action / rejected) and the store has to update and resubmit it.
 */
final class VendorComplianceBadgeCounter implements PanelBadgeCounter
{
    public const KEY = 'settings.compliance';

    public function __construct(private readonly ComplianceProfileRepositoryContract $compliance) {}

    public function surface(): string
    {
        return 'vendor';
    }

    public function counts(?Authenticatable $user): array
    {
        $tenantId = tenancy()->initialized ? tenant()?->getTenantKey() : null;

        if (! $user instanceof VendorStaff || $tenantId === null || ! $user->can('settings.compliance.view')) {
            return [];
        }

        $status = $this->compliance->statusForTenant((int) $tenantId);

        return [self::KEY => in_array($status, [ComplianceStatus::NeedsAction, ComplianceStatus::Rejected], true) ? 1 : 0];
    }
}
