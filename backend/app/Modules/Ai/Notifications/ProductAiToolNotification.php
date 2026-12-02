<?php

namespace App\Modules\Ai\Notifications;

use App\Modules\Notifications\Enums\NotificationCategory;
use App\Modules\Notifications\Notifications\PanelNotification;

/**
 * The staff member who started a queued product AI tool (price data, social posts): it is
 * ready, or it failed. Vendor inbox + mail + Reverb. Texts:
 * ai::tools.notifications.<event>.title / .body (events: price_ready, price_failed,
 * social_ready, social_failed).
 */
class ProductAiToolNotification extends PanelNotification
{
    /**
     * @param  array<string, string|int>  $parameters
     */
    public function __construct(
        public readonly string $eventName,
        public readonly array $parameters,
        public readonly ?string $link = null,
    ) {
        parent::__construct();
    }

    public function category(): NotificationCategory
    {
        return NotificationCategory::System;
    }

    public function event(): string
    {
        return 'product_ai_'.$this->eventName;
    }

    protected function titleKey(): string
    {
        return 'ai::tools.notifications.'.$this->eventName.'.title';
    }

    protected function bodyKey(): string
    {
        return 'ai::tools.notifications.'.$this->eventName.'.body';
    }

    /**
     * @return array<string, string|int>
     */
    protected function params(): array
    {
        return $this->parameters;
    }

    protected function url(): ?string
    {
        return $this->link;
    }
}
