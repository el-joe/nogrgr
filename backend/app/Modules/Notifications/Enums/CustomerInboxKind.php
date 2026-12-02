<?php

namespace App\Modules\Notifications\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Row type of the customer notifications page (storefront shell spec, section 5): the icon
 * and its tone. Read from the stored `event` of a customer inbox row.
 */
enum CustomerInboxKind: string
{
    use HasEnumHelpers;

    case Order = 'order';
    case Shipping = 'shipping';
    case Returns = 'returns';
    case Offer = 'offer';
    case BackInStock = 'back_in_stock';
    case Support = 'support';
    case Review = 'review';

    public static function fromEvent(string $event): self
    {
        return match (true) {
            $event === 'back_in_stock' => self::BackInStock,
            str_starts_with($event, 'return') => self::Returns,
            str_starts_with($event, 'ticket_') => self::Support,
            str_starts_with($event, 'review_') => self::Review,
            str_starts_with($event, 'offer') || str_starts_with($event, 'promotion') || str_starts_with($event, 'price_drop') => self::Offer,
            str_starts_with($event, 'shipping_'), in_array($event, ['shipped', 'delivered', 'order_shipped', 'order_delivered'], true) => self::Shipping,
            default => self::Order,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Order => 'box',
            self::Shipping => 'truck',
            self::Returns => 'return',
            self::Offer => 'percent',
            self::BackInStock => 'refresh',
            self::Support => 'lifebuoy',
            self::Review => 'star',
        };
    }

    /**
     * Tone of the icon circle: info (orders), warning (offers, reviews), success (back in stock).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Offer, self::Review => 'warning',
            self::BackInStock => 'success',
            default => 'info',
        };
    }
}
