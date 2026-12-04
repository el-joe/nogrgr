<?php

namespace App\Modules\Platform\Support;

use App\Modules\Identity\Models\Admin;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Enums\DomainRequestStatus;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Repositories\Contracts\ComplianceProfileRepositoryContract;
use App\Modules\Platform\Repositories\Contracts\DomainRequestRepositoryContract;
use App\Modules\Platform\Repositories\Contracts\TenantRepositoryContract;
use App\Modules\Platform\Repositories\Contracts\VendorRegistrationRepositoryContract;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar, Vendors group (central tables; the group shows the sum):
 *   "vendors.index"      stores whose provisioning failed (retry from the store page);
 *   "vendors.pending"    sign-ups that have not finished payment / setup (follow up);
 *   "vendors.compliance" compliance profiles waiting for review (needs_review);
 *   "vendors.domains"    custom domain requests still pending (check DNS / connect).
 */
final class VendorsBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly TenantRepositoryContract $tenants,
        private readonly VendorRegistrationRepositoryContract $registrations,
        private readonly ComplianceProfileRepositoryContract $compliance,
        private readonly DomainRequestRepositoryContract $domains,
    ) {}

    public function surface(): string
    {
        return 'admin';
    }

    public function counts(?Authenticatable $user): array
    {
        if (! $user instanceof Admin) {
            return [];
        }

        $counts = [];

        if ($user->can('vendors.view')) {
            $counts['vendors.index'] = $this->tenants->countByStatus(TenantStatus::Failed);
            $counts['vendors.pending'] = $this->registrations->countPending();
        }

        if ($user->can('vendors.kyc.view')) {
            $counts['vendors.compliance'] = $this->compliance->countByStatus(ComplianceStatus::NeedsReview);
        }

        if ($user->can('vendors.domains.view')) {
            $counts['vendors.domains'] = $this->domains->countByStatus(DomainRequestStatus::Pending);
        }

        return $counts;
    }
}
