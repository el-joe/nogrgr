<?php

namespace App\Shared\Media\Rules;

use App\Shared\Media\BannerSize;
use Closure;
use GdImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Standard banner upload check (decision #214): at least the slot's minimum width × height
 * AND the same shape (width / height within ±0.5 %). Larger images of the right shape pass
 * and are downscaled by the ImageOptimizer. `$size` null = the slot is not known yet (an
 * invalid placement already fails its own rule), nothing to check.
 */
final class BannerImageSize implements ValidationRule
{
    public function __construct(
        private readonly ?BannerSize $size,
        private readonly string $device = 'desktop',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->size === null || ! $value instanceof UploadedFile) {
            return;
        }

        [$width, $height] = self::dimensions($value);

        if ($width === null || $height === null) {
            $fail(__('ui.banner_image.unreadable'));

            return;
        }

        $message = self::message($this->size, $this->device, $width, $height);

        if ($message !== null) {
            $fail($message);
        }
    }

    /**
     * The refusal text for an image of this size, or null when it is accepted.
     */
    public static function message(BannerSize $size, string $device, int $width, int $height): ?string
    {
        [$minWidth, $minHeight] = $size->for($device);
        $values = ['width' => $minWidth, 'height' => $minHeight, 'actual_width' => $width, 'actual_height' => $height];

        return match ($size->problem($width, $height, $device)) {
            'shape' => __('ui.banner_image.wrong_shape', $values + ['ratio' => $size->ratioLabel($device), 'double_width' => $minWidth * 2, 'double_height' => $minHeight * 2]),
            'small' => __('ui.banner_image.too_small', $values),
            default => null,
        };
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private static function dimensions(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $size = is_string($path) && $path !== '' ? @getimagesize($path) : false;

        if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
            return [(int) $size[0], (int) $size[1]];
        }

        $image = is_string($path) && $path !== '' ? @imagecreatefromstring((string) @file_get_contents($path)) : false;

        if ($image instanceof GdImage) {
            $dimensions = [imagesx($image), imagesy($image)];
            imagedestroy($image);

            return $dimensions;
        }

        return [null, null];
    }
}
