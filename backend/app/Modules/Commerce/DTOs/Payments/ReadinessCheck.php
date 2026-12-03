<?php

namespace App\Modules\Commerce\DTOs\Payments;

use App\Modules\Commerce\Enums\ReadinessState;

/**
 * One line of the payment readiness report: `key` names the translated title
 * (commerce::readiness.checks.<key>), `detail` is the already translated explanation of
 * the current state and `url` the page that fixes it (null = the viewer may not open it).
 * `optional` = a nice-to-have (Apple Pay / Google Pay, decision #183): shown, never counted,
 * also once it is done.
 */
final readonly class ReadinessCheck
{
    public function __construct(
        public string $key,
        public ReadinessState $state,
        public string $detail,
        public ?string $url = null,
        public ?string $action = null,
        public bool $optional = false,
    ) {}

    /** Counted in the score: every check except the optional ones, whatever their state (QA-DEC-008). */
    public function isRequired(): bool
    {
        return ! $this->optional && $this->state !== ReadinessState::Optional;
    }
}
