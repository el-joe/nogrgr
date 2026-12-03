<?php

namespace App\Modules\Commerce\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * State of the store gateway's automatically created webhook (decision #213).
 */
enum WebhookStatus: string
{
    use HasEnumHelpers;

    case Connected = 'connected';
    case Failed = 'failed';
}
