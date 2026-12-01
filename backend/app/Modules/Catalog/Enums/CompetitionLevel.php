<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Today's chances "competition" tile from category saturation (other offered products in
 * the product's primary category): Low (0–1), Medium (2–4), High (5+). Points feed the
 * opportunity score (less competition = more points).
 */
enum CompetitionLevel: string
{
    use HasEnumHelpers;

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';

    public static function of(int $categoryPeers): self
    {
        return match (true) {
            $categoryPeers <= 1 => self::Low,
            $categoryPeers <= 4 => self::Medium,
            default => self::High,
        };
    }

    public function points(): int
    {
        return match ($this) {
            self::Low => 100,
            self::Medium => 55,
            self::High => 15,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Low => 'success',
            self::Medium => 'warning',
            self::High => 'danger',
        };
    }
}
