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

    /** @var array<string, string>|null "<scope>:<disk>:<path>" => sha1 of the pack file it was made from */
    private ?array $hashes = null;

    private bool $dirty = false;

    public int $imported = 0;

    public int $reused = 0;

    public function __construct(private readonly ImageOptimizer $optimizer, private readonly DemoImagePack $pack) {}

    public static function indexPath(): string
    {
        return storage_path('app/demo-media-index.json');
    }

    /**
     * @param  string  $relative  pack path, e.g. "products/phone-black.avif"
     * @return StoredImage|null null when the pack does not hold the image
     */
    public function import(string $relative, string $directory, ImagePlacement $placement, string $disk = 'public'): ?StoredImage
    {
        if (! $this->pack->has($relative)) {
            return null;
        }

        return $this->storeFile($this->pack->absolute($relative), $directory, $placement, pathinfo($relative, PATHINFO_FILENAME), $disk);
    }

    /**
     * Stores an extracted pack file under `<directory>/<name>.avif`. The file is re-encoded when it is missing, when a
     * sized copy is missing, or when the pack file changed since the stored copy was made (content hash), so a
     * regenerated picture under the same key replaces the old one; otherwise the stored files are re-used.
     */
    public function storeFile(string $absolute, string $directory, ImagePlacement $placement, string $name, string $disk = 'public'): StoredImage
    {
        $path = trim($directory, '/').'/'.$name.'.avif';
        $memoKey = $this->scope().':'.$disk.':'.$placement->value.':'.$path;

        if (isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        $hash = (string) sha1_file($absolute);
        $indexKey = $this->scope().':'.$disk.':'.$path;
        $known = ($this->hashes ??= $this->load())[$indexKey] ?? null;

        if ($known === $hash && $this->optimizer->isOptimized($disk, $path, $placement)) {
            $this->reused++;

            return $this->memo[$memoKey] = $this->describe($disk, $path);
        }

        $this->imported++;
        $this->hashes[$indexKey] = $hash;
        $this->dirty = true;

        return $this->memo[$memoKey] = $this->optimizer->storeLocal($absolute, $directory, $disk, $placement, $name);
    }

    /**
     * Writes the content-hash index (call once at the end of a run, also after a failure).
     */
    public function save(): void
    {
        if ($this->dirty && $this->hashes !== null) {
            file_put_contents(self::indexPath(), json_encode($this->hashes, JSON_UNESCAPED_SLASHES));
            $this->dirty = false;
        }
    }

    private function scope(): string
    {
        return function_exists('tenant') && tenant() !== null ? 'tenant'.tenant()->getTenantKey() : 'central';
    }

    /**
     * @return array<string, string>
     */
    private function load(): array
    {
        $data = is_file(self::indexPath()) ? json_decode((string) file_get_contents(self::indexPath()), true) : [];

        return is_array($data) ? $data : [];
    }

    private function describe(string $disk, string $path): StoredImage
    {
        $storage = Storage::disk($disk);
        $size = @getimagesizefromstring((string) $storage->get($path));

        return new StoredImage($disk, $path, is_array($size) ? (int) $size[0] : null, is_array($size) ? (int) $size[1] : null, (int) $storage->size($path), 'image/avif', true);
    }
}
