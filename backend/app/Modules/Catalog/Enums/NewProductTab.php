<?php

namespace App\Modules\Catalog\Enums;

/**
 * Tabs of Vendor › Products › New products (decision #181): central products waiting for
 * the store's decision, and the ones it rejected (restorable).
 */
enum NewProductTab: string
{
    case Pending = 'pending';
    case Rejected = 'rejected';

    public function label(): string
    {
        return (string) __('catalog::vendor.new.tabs.'.$this->value);
    }
}
