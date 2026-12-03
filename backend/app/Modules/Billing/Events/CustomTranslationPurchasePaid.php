<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A store paid for a custom AI translation run of its own content into one language
 * (decision #199). Localization listens and queues the run (once per purchase).
 * Plain scalars so listeners need no Billing model.
 */
final class CustomTranslationPurchasePaid
{
    use Dispatchable;

    /**
     * @param  list<string>|null  $sections  run sections (null = the whole store)
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $languageCode,
        public readonly int $addonPurchaseId,
        public readonly ?array $sections = null,
    ) {}
}
