<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * State of one product AI run in History (decision #218): queued / running while any of its
 * posts or countries is still working, then ready, partial (some failed) or failed.
 */
enum AiRunOutcome: string
{
    use HasEnumHelpers;

    case Queued = 'queued';
    case Running = 'running';
    case Ready = 'ready';
    case Partial = 'partial';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Ready => 'success',
            self::Partial => 'warning',
            self::Failed => 'danger',
            default => 'info',
        };
    }
}
