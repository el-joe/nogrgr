<?php

namespace App\Modules\Commerce\DTOs\Payments;

use App\Modules\Commerce\Enums\ReadinessState;

/**
 * Payment readiness of the current store: the checks per group (gateways, payouts) and
 * the score over the required ones. `offered` = the platform offers the store a gateway.
 */
final readonly class PaymentReadinessReport
{
    /**
     * @param  array<string, list<ReadinessCheck>>  $groups  group key => checks
     */
    public function __construct(
        public array $groups,
        public bool $offered,
    ) {}

    /**
     * @return list<ReadinessCheck>
     */
    public function checks(): array
    {
        return array_merge(...array_values($this->groups));
    }

    public function total(): int
    {
        return count(array_filter($this->checks(), static fn (ReadinessCheck $check): bool => $check->isRequired()));
    }

    public function passed(): int
    {
        return count(array_filter($this->checks(), static fn (ReadinessCheck $check): bool => $check->isRequired() && $check->state === ReadinessState::Ok));
    }

    public function attention(): int
    {
        return $this->total() - $this->passed();
    }

    public function percent(): int
    {
        return $this->total() > 0 ? (int) round($this->passed() / $this->total() * 100) : 0;
    }

    public function isReady(): bool
    {
        return $this->offered && $this->attention() === 0;
    }
}
