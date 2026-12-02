<?php

namespace App\Modules\Ai\DTOs;

use App\Shared\DTOs\BaseDTO;

/**
 * Admin create / edit of a trusted retailer of the price finder.
 */
final class TrustedRetailerData extends BaseDTO
{
    public function __construct(
        public readonly int $countryId,
        public readonly string $name,
        public readonly string $domain,
        public readonly bool $isActive = true,
    ) {}
}
