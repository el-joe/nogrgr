<?php

namespace App\Modules\Localization\Listeners;

use App\Modules\Billing\Events\CustomTranslationPurchasePaid;
use App\Modules\Localization\Services\CustomTranslationService;

/**
 * A custom AI translation run was paid (decision #199, inline card, hosted page, webhook
 * or admin): queue its run once per purchase (StoreTranslationRunQueued → redis-long).
 */
class QueueCustomTranslationRun
{
    public function __construct(private readonly CustomTranslationService $custom) {}

    public function handle(CustomTranslationPurchasePaid $event): void
    {
        $this->custom->queuePaidRun($event->tenantId, $event->languageCode, $event->addonPurchaseId, $event->sections);
    }
}
