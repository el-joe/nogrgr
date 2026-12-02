<?php

namespace App\Modules\Ai\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * State of a saved AI output of a store product (price data, social post): waiting in the
 * queue → running → ready | failed. A previous result stays readable while a re-fetch runs.
 */
enum AiRunStatus: string
{
    use HasEnumHelpers;

    case Queued = 'queued';
    case Running = 'running';
    case Ready = 'ready';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }
}
