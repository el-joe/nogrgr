<?php

namespace App\Modules\Commerce\DTOs\Payments;

use App\Modules\Commerce\Enums\ReadinessState;

/**
 * One line of the payment readiness report: `key` names the translated title
 * (commerce::readiness.checks.<key>), `detail` is the already translated explanation of
 * the current state and `url` the page that fixes it (null = the viewer may not open it).
 */
final readonly class ReadinessCheck
{
    public function __construct(
        public string $key,
        public ReadinessState $state,
        public string $detail,
        public ?string $url = null,
        public ?string $action = null,
    ) {}
}
