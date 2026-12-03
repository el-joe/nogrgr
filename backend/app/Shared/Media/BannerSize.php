<?php

namespace App\Shared\Media;

/**
 * The ONE standard banner size per slot, the same in all 13 themes (client decision #214).
 * Every banner has a desktop and a phone image. An upload must be at least the minimum
 * size AND have the same shape (width / height within ±0.5 %); larger images of the same
 * shape are downscaled by the ImageOptimizer (ImagePlacement::Banner / BannerMobile / FlashSale).
 *
 *   slot        desktop upload   phone upload   shown desktop (1440)     shown phone (390)
 *   hero        1440 × 540 8:3   780 × 416 15:8  full width × 540         390 × 208
 *   side        936 × 520  9:5   780 × 416 15:8  466 × 258 (Market tiles) 390 × 208 (hero slide)
 *   promo       1350 × 600 9:4   720 × 400 9:5   670 × 300                358 × 200
 *   flash sale  1440 × 160 9:1   780 × 208 15:4  full width × 160         390 × 104
 *
 * Tablet (640–1023) shows the desktop image at its own shape, scaled to the box width.
 */
enum BannerSize: string
{
    case Hero = 'hero';
    case Side = 'side';
    case Promo = 'promo';
    case FlashSale = 'flash_sale';

    /** Allowed shape difference: ±0.5 % (rounding such as 2161 × 810). */
    public const RATIO_TOLERANCE = 0.005;

    /**
     * Minimum desktop upload [width, height].
     *
     * @return array{0: int, 1: int}
     */
    public function desktop(): array
    {
        return match ($this) {
            self::Hero => [1440, 540],
            self::Side => [936, 520],
            self::Promo => [1350, 600],
            self::FlashSale => [1440, 160],
        };
    }

    /**
     * Minimum phone upload [width, height].
     *
     * @return array{0: int, 1: int}
     */
    public function phone(): array
    {
        return match ($this) {
            self::Hero, self::Side => [780, 416],
            self::Promo => [720, 400],
            self::FlashSale => [780, 208],
        };
    }

    /**
     * @return array{0: int, 1: int}
     */
    public function for(string $device): array
    {
        return $device === 'phone' ? $this->phone() : $this->desktop();
    }

    /**
     * The shape as a short ratio, e.g. "8:3".
     */
    public function ratioLabel(string $device): string
    {
        [$width, $height] = $this->for($device);
        $gcd = self::gcd($width, $height);

        return ($width / $gcd).':'.($height / $gcd);
    }

    /**
     * Whether an image of this size has the standard shape (and is not smaller than the
     * minimum). Null sizes (unknown) are never standard.
     */
    public function matches(?int $width, ?int $height, string $device): bool
    {
        return $this->problem($width, $height, $device) === null;
    }

    /**
     * Why an image of this size is refused: 'small', 'shape' or null when it is accepted.
     * The shape is checked first: a wrong shape is the more useful message.
     */
    public function problem(?int $width, ?int $height, string $device): ?string
    {
        if ($width === null || $height === null || $width <= 0 || $height <= 0) {
            return 'shape';
        }

        [$minWidth, $minHeight] = $this->for($device);
        $ratio = $minWidth / $minHeight;

        if (abs(($width / $height) / $ratio - 1) > self::RATIO_TOLERANCE) {
            return 'shape';
        }

        return $width < $minWidth || $height < $minHeight ? 'small' : null;
    }

    /**
     * Desktop and phone sizes of every slot, for the panels' client-side check.
     *
     * @return array<string, array{desktop: array{0: int, 1: int}, phone: array{0: int, 1: int}, desktop_ratio: string, phone_ratio: string}>
     */
    public static function table(): array
    {
        $table = [];

        foreach (self::cases() as $case) {
            $table[$case->value] = [
                'desktop' => $case->desktop(),
                'phone' => $case->phone(),
                'desktop_ratio' => $case->ratioLabel('desktop'),
                'phone_ratio' => $case->ratioLabel('phone'),
            ];
        }

        return $table;
    }

    private static function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : self::gcd($b, $a % $b);
    }
}
