<?php

namespace App\Modules\Platform\DTOs;

use App\Modules\Platform\Enums\SetupStep;
use App\Shared\DTOs\BaseDTO;

/**
 * Setup checklist + progress (VEN-007b / VEN-008 widget / sidebar setup badge).
 * `completed` / `total` count the required and skippable steps only (optional steps are
 * listed, not counted). `provisioning` = the store database is not ready yet, so the
 * store-side steps are unknown and the views show the "setting up your store" state.
 */
final class SetupProgressData extends BaseDTO
{
    /**
     * @param  list<SetupStepData>  $steps
     */
    public function __construct(
        public readonly array $steps,
        public readonly int $completed,
        public readonly int $total,
        public readonly bool $tourFinished,
        public readonly bool $provisioning = false,
        public readonly bool $launched = false,
    ) {}

    public function percent(): int
    {
        return $this->total === 0 ? 100 : (int) floor($this->completed * 100 / $this->total);
    }

    public function remaining(): int
    {
        return max(0, $this->total - $this->completed);
    }

    public function isComplete(): bool
    {
        return ! $this->provisioning && $this->completed >= $this->total;
    }

    public function next(): ?SetupStepData
    {
        foreach ($this->steps as $step) {
            if (! $step->state->isComplete() && ! $step->step->isOptional()) {
                return $step;
            }
        }

        return null;
    }

    public function step(SetupStep $step): ?SetupStepData
    {
        foreach ($this->steps as $item) {
            if ($item->step === $step) {
                return $item;
            }
        }

        return null;
    }
}
