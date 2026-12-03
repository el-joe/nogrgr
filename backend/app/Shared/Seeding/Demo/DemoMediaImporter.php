<?php

namespace App\Shared\Seeding\Demo;

use App\Shared\Media\ImageOptimizer;
use App\Shared\Media\ImagePlacement;
use App\Shared\Media\StoredImage;
use Illuminate\Support\Facades\Storage;

/**
 * Imports pack images through the project's normal media pipeline (ImageOptimizer: AVIF
 * main file + the placement's sized copies, never another format for the main file).
 * Key-based idempotency: the target file name is the pack key, so a re-run finds the
 * optimized files already on the disk and re-uses them instead of encoding again.
 */
final class DemoMediaImporter
{
    /** @var array<string, StoredImage> */
    private array $memo = [];

    public int $imported = 0;

    public int $reused = 0;

    public function __construct(private readonly ImageOptimizer $optimizer, private readonly DemoImagePack $pack) {}

    /**
     * @param  string  $relative  pack path, e.g. "products/phone-black.avif"
     * @return StoredImage|null null when the pack does not hold the image
     */
    public function import(string $relative, string $directory, ImagePlacement $placement, string $disk = 'public'): ?StoredImage
    {
        if (! $this->pack->has($relative)) {
            return null;
        }

        $name = pathinfo($relative, PATHINFO_FILENAME);
        $path = trim($directory, '/').'/'.$name.'.avif';
        $memoKey = $disk.':'.$placement->value.':'.$path;

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        if ($this->optimizer->isOptimized($disk, $path, $placement)) {
            $this->reused++;

            return $this->memo[$memoKey] = $this->describe($disk, $path);
        }

        $this->imported++;

        return $this->memo[$memoKey] = $this->optimizer->storeLocal($this->pack->absolute($relative), $directory, $disk, $placement, $name);
    }

    private function describe(string $disk, string $path): StoredImage
    {
        $storage = Storage::disk($disk);
        $size = @getimagesizefromstring((string) $storage->get($path));

        return new StoredImage($disk, $path, is_array($size) ? (int) $size[0] : null, is_array($size) ? (int) $size[1] : null, (int) $storage->size($path), 'image/avif', true);
    }
}
