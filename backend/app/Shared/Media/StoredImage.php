<?php

namespace App\Shared\Media;

/**
 * Result of storing / converting one image: the main file (what the DB references)
 * plus every sibling copy written for it. `converted` is false when the file was kept
 * as uploaded (SVG, animated GIF, ICO, undecodable data).
 */
final readonly class StoredImage
{
    /**
     * @param  array<string, string>  $copies  size name => path
     */
    public function __construct(
        public string $disk,
        public string $path,
        public ?int $width,
        public ?int $height,
        public int $size,
        public string $mime,
        public bool $converted,
        public array $copies = [],
    ) {}

    /**
     * Main file + copies.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        return array_values(array_unique([$this->path, ...array_values($this->copies)]));
    }
}
