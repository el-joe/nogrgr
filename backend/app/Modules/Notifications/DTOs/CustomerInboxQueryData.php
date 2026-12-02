<?php

namespace App\Modules\Notifications\DTOs;

use App\Shared\DTOs\BaseDTO;

/**
 * One page of the customer notifications page (storefront account › Notifications).
 */
final class CustomerInboxQueryData extends BaseDTO
{
    public const PER_PAGE = 15;

    public function __construct(
        public readonly int $page = 1,
    ) {}
}
