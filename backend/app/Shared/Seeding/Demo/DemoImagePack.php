<?php

namespace App\Shared\Seeding\Demo;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * The demo image pack (`database/seed-assets/demo-images.zip`: manifest.json + AVIF files
 * only, laid out as categories/<slug>.avif, brands/<slug>.avif, banners/<key>.avif,
 * products/<image-key>.avif). Extracted to a unique `storage/app/demo-seed-<token>` folder
 * that the caller MUST remove with cleanup() in a finally block; the zip is never touched.
 */
final class DemoImagePack
{
    public const DEFAULT_ZIP = 'database/seed-assets/demo-images.zip';

    private ?string $directory = null;

    /** @var array<string, true>|null */
    private ?array $files = null;

    public function __construct(private readonly ?string $zipPath = null) {}

    public function zipPath(): string
    {
        return $this->zipPath ?? base_path(self::DEFAULT_ZIP);
    }

    public function exists(): bool
    {
        return is_file($this->zipPath());
    }

    /**
     * Unzips the AVIF files + manifest (entries with another extension or a path escaping the folder are ignored).
     */
    public function extract(): void
    {
        if (! $this->exists()) {
            throw new RuntimeException('The demo image pack is missing: '.$this->zipPath().'. Create it with `php artisan demo:images:generate --zip`.');
        }

        $zip = new ZipArchive;

        if ($zip->open($this->zipPath()) !== true) {
            throw new RuntimeException('The demo image pack cannot be opened: '.$this->zipPath());
        }

        $this->directory = storage_path('app/demo-seed-'.Str::lower(Str::random(16)));
        File::ensureDirectoryExists($this->directory);
        $safe = [];

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (str_ends_with($name, '/') || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                    continue;
                }

                if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['avif', 'json'], true)) {
                    continue;
                }

                $safe[] = $name;
            }

            if ($safe === [] || ! $zip->extractTo($this->directory, $safe)) {
                throw new RuntimeException('The demo image pack is empty or could not be extracted.');
            }
        } finally {
            $zip->close();
        }

        $this->files = array_fill_keys(array_values(array_filter($safe, static fn (string $name): bool => str_ends_with(strtolower($name), '.avif'))), true);
    }

    public function directory(): ?string
    {
        return $this->directory;
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        $file = $this->directory.'/manifest.json';

        if ($this->directory === null || ! is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Relative pack path (e.g. "products/phone-black.avif") when the pack holds it.
     */
    public function has(string $relative): bool
    {
        return isset($this->files[$relative]);
    }

    public function absolute(string $relative): string
    {
        return $this->directory.'/'.$relative;
    }

    public function count(): int
    {
        return count($this->files ?? []);
    }

    /**
     * Removes the extracted folder (safe to call repeatedly and when nothing was extracted).
     */
    public function cleanup(): void
    {
        if ($this->directory !== null && is_dir($this->directory) && str_starts_with(basename($this->directory), 'demo-seed-')) {
            File::deleteDirectory($this->directory);
        }

        $this->directory = null;
        $this->files = null;
    }
}
