<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use Carbon\CarbonInterface;

/**
 * Outcome of one store's initial catalog sync (decision #205).
 */
final readonly class InitialCatalogSyncResult
{
    public function __construct(
        public int $tenantId,
        public int $imported,
        public int $rejectedKept,
        public CarbonInterface $cutoff,
        public bool $cutoffWasSet,
        public bool $dryRun,
        public int $durationMs,
    ) {}
}
