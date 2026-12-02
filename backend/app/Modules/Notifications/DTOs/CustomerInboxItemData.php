<?php

namespace App\Modules\Notifications\DTOs;

use App\Modules\Notifications\Enums\CustomerInboxKind;
use App\Shared\DTOs\BaseDTO;

/**
 * A row of the customer notifications page, already translated: `day` is the group
 * (today / yesterday / earlier), `openUrl` marks the row read and goes to its target.
 */
final class CustomerInboxItemData extends BaseDTO
{
    public function __construct(
        public readonly string $id,
        public readonly CustomerInboxKind $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly string $day,
        public readonly string $time,
        public readonly string $datetime,
        public readonly bool $unread,
        public readonly string $openUrl,
    ) {}
}
