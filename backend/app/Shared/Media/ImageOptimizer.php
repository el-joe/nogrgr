<?php

namespace App\Shared\Media;

use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The one way images reach storage (decision #171). Every panel upload, import and
 * the `images:optimize-avif` backfill go through here:
 *
 *  - the image is decoded with GD (EXIF orientation applied), fitted into the
 *    placement's box (aspect kept, never cropped, never upscaled) and encoded as
 *    AVIF (or PNG for favicon / e-mail / app art, see ImagePlacement::format());
 *  - the placement's smaller copies (`-card`, `-thumb`, `-md`) and non-AVIF
 *    fallbacks (`-og.jpg` link previews, `-email.png`) are written beside it;
 *  - files GD cannot or should not re-encode (SVG, ICO, animated GIF, broken data)
 *    are stored unchanged, so an upload never fails because of conversion.
 *
 * Synchronous on purpose: a 1500 px photo encodes in < 0.5 s per size, and the DB
 * must reference the final AVIF path immediately (no queue worker needed).
 */
class ImageOptimizer
{
    /** libavif speed (0 slowest / best … 10 fastest). */
    public const AVIF_SPEED = 6;

    public const JPEG_QUALITY = 82;

    /**
     * Stores an uploaded file under `$directory` on `$disk`.
     */
    public function store(UploadedFile $file, string $directory, string $disk, ImagePlacement $placement, ?string $name = null): StoredImage
    {
        $name ??= Str::random(40);
        $source = (string) ($file->getRealPath() ?: $file->getPathname());
        $contents = (string) file_get_contents($source);
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');

        return $this->storeContents($contents, $extension, trim($directory, '/'), $disk, $placement, $name);
    }

    /**
     * Stores a local file (seeders, imports, AI output).
     */
    public function storeLocal(string $source, string $directory, string $disk, ImagePlacement $placement, ?string $name = null): StoredImage
    {
        $contents = @file_get_contents($source);

        if ($contents === false) {
            throw new RuntimeException("Image [{$source}] cannot be read.");
        }

        $name ??= pathinfo($source, PATHINFO_FILENAME);

        return $this->storeContents($contents, strtolower(pathinfo($source, PATHINFO_EXTENSION) ?: 'bin'), trim($directory, '/'), $disk, $placement, $name);
    }

    /**
     * Stores raw image bytes (downloads, generated images).
     */
    public function storeContents(string $contents, string $extension, string $directory, string $disk, ImagePlacement $placement, string $name): StoredImage
    {
        $storage = Storage::disk($disk);
        $base = ($directory !== '' ? $directory.'/' : '').$name;
        $image = $this->shouldConvert($contents, $extension) ? $this->decode($contents) : null;

        if ($image === null) {
            $path = $base.'.'.$extension;
            $storage->put($path, $contents);

            return $this->untouched($disk, $path, $contents);
        }

        try {
            return $this->write($storage, $disk, $image, $base, $placement);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * Converts a file already on `$disk` (backfill). The new main file is
     * `<same base>.<format>`; the original is left in place (the caller deletes it once
     * every DB reference points at the new path). Returns null when the file is
     * missing or cannot be decoded.
     */
    public function convertStored(string $disk, string $path, ImagePlacement $placement): ?StoredImage
    {
        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            return null;
        }

        $contents = (string) $storage->get($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! $this->shouldConvert($contents, $extension)) {
            return null;
        }

        $image = $this->decode($contents);

        if ($image === null) {
            return null;
        }

        try {
            return $this->write($storage, $disk, $image, preg_replace('/\.[^.\/]+$/', '', $path) ?? $path, $placement);
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * True when `$path` is already the optimizer's output for the placement (main
     * file in the right format and every copy present): the backfill skips it.
     */
    public function isOptimized(string $disk, string $path, ImagePlacement $placement): bool
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== $placement->format()->extension()) {
            return false;
        }

        $storage = Storage::disk($disk);

        foreach ($this->copyPaths($path, $placement) as $copy) {
            if (! $storage->exists($copy)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every sibling copy the optimizer writes for a main file.
     *
     * @return array<string, string>
     */
    public function copyPaths(string $path, ImagePlacement $placement): array
    {
        $base = preg_replace('/\.[^.\/]+$/', '', $path) ?? $path;
        $extension = $placement->format()->extension();
        $copies = [];

        foreach (array_keys($placement->sizes()) as $size) {
            $copies[$size] = $base.'-'.$size.'.'.$extension;
        }

        foreach ($placement->fallbacks() as $size => [, $format]) {
            $copies[$size] = $base.'-'.$size.'.'.$format->extension();
        }

        return $copies;
    }

    /**
     * Deletes a main file and every copy the placement writes for it.
     */
    public function delete(string $disk, ?string $path, ?ImagePlacement $placement = null): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $paths = [$path];

        foreach ($placement !== null ? [$placement] : ImagePlacement::cases() as $case) {
            $paths = [...$paths, ...array_values($this->copyPaths($path, $case))];
        }

        Storage::disk($disk)->delete(array_values(array_unique($paths)));
    }

    private function write(Filesystem $storage, string $disk, GdImage $image, string $base, ImagePlacement $placement): StoredImage
    {
        $format = $placement->format();
        $main = $this->fit($image, $placement->box());
        $binary = $this->encode($main, $format, $placement->quality());
        $path = $base.'.'.$format->extension();
        $storage->put($path, $binary);

        $copies = [];

        foreach ($placement->sizes() as $size => $box) {
            $copies[$size] = $base.'-'.$size.'.'.$format->extension();
            $resized = $this->fit($main, $box);
            $storage->put($copies[$size], $resized === $main ? $binary : $this->encode($resized, $format, $placement->quality()));
            $this->release($resized, $main);
        }

        foreach ($placement->fallbacks() as $size => [$box, $fallbackFormat]) {
            $copies[$size] = $base.'-'.$size.'.'.$fallbackFormat->extension();
            $resized = $this->fit($main, $box);
            $storage->put($copies[$size], $this->encode($resized, $fallbackFormat, $placement->quality()));
            $this->release($resized, $main);
        }

        $stored = new StoredImage($disk, $path, imagesx($main), imagesy($main), strlen($binary), $format->mime(), true, $copies);
        $this->release($main, $image);

        return $stored;
    }

    private function shouldConvert(string $contents, string $extension): bool
    {
        if (in_array($extension, ['svg', 'svgz', 'ico', 'mp4', 'webm', 'mov', 'pdf'], true)) {
            return false;
        }

        // Animated GIF / WebP: GD keeps only the first frame, store them as uploaded.
        if (str_starts_with($contents, 'GIF8') && preg_match_all('/\x00\x21\xF9\x04/', $contents) > 1) {
            return false;
        }

        return ! (str_starts_with($contents, 'RIFF') && str_contains(substr($contents, 0, 64), 'ANIM'));
    }

    private function decode(string $contents): ?GdImage
    {
        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            return null;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $this->orient($image, $contents);
    }

    /**
     * Applies the JPEG EXIF orientation (phone photos), GD ignores it.
     */
    private function orient(GdImage $image, string $contents): GdImage
    {
        if (! str_starts_with($contents, "\xFF\xD8") || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($contents));
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    /**
     * Scales the image down into the box (contain); returns the same instance when it
     * already fits.
     *
     * @param  array{0: int, 1: int}  $box
     */
    private function fit(GdImage $image, array $box): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min($box[0] / $width, $box[1] / $height);

        if ($ratio >= 1) {
            return $image;
        }

        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $resized;
    }

    private function encode(GdImage $image, ImageFormat $format, int $quality): string
    {
        if ($format === ImageFormat::Jpeg) {
            $image = $this->flatten($image);
        }

        ob_start();

        $ok = match ($format) {
            ImageFormat::Avif => imageavif($image, null, $quality, self::AVIF_SPEED),
            ImageFormat::Png => imagepng($image, null, 9),
            ImageFormat::Jpeg => imagejpeg($image, null, self::JPEG_QUALITY),
        };

        $binary = (string) ob_get_clean();

        if (! $ok || $binary === '') {
            throw new RuntimeException("The image could not be encoded as {$format->value}.");
        }

        return $binary;
    }

    /**
     * JPEG has no alpha: transparent pixels go on white.
     */
    private function flatten(GdImage $image): GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    private function release(GdImage $image, GdImage $keep): void
    {
        if ($image !== $keep) {
            imagedestroy($image);
        }
    }

    private function untouched(string $disk, string $path, string $contents): StoredImage
    {
        $size = @getimagesizefromstring($contents);

        return new StoredImage(
            $disk,
            $path,
            is_array($size) ? (int) $size[0] : null,
            is_array($size) ? (int) $size[1] : null,
            strlen($contents),
            is_array($size) ? (string) $size['mime'] : 'application/octet-stream',
            false,
        );
    }
}
