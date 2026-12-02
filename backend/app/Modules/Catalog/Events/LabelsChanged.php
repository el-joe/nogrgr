<?php

namespace App\Modules\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A platform product label was created, edited, switched, re-ordered or deleted (fired after
 * commit). The storefront rebuilds its product index of every store, so cards and product
 * pages show the change at once (decision #175).
 */
final class LabelsChanged
{
    use Dispatchable;

    /** Same shape as BadgesChanged: null = every store. */
    public function __construct(public readonly ?int $tenantId = null) {}
}
