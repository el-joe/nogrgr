<?php

namespace App\Modules\Ai\DTOs;

use App\Modules\Ai\Enums\AiAction;
use App\Modules\Ai\Enums\AiProvider;
use App\Shared\DTOs\BaseDTO;

/**
 * Can an AI action run right now? When not, `reason` is the translated sentence shown on
 * the disabled button (provider cannot do it, not connected yet, last connection test
 * failed) — a click never has to fail to tell the user.
 */
final class AiAvailability extends BaseDTO
{
    public function __construct(
        public readonly AiAction $action,
        public readonly AiProvider $provider,
        public readonly bool $available,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return array{available: bool, reason: string|null, provider: string}
     */
    public function toClient(): array
    {
        return ['available' => $this->available, 'reason' => $this->reason, 'provider' => $this->provider->value];
    }
}
